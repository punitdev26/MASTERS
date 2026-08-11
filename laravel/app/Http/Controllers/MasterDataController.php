<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\DrossItem;
use App\Models\DrossType;
use App\Models\MotherCoilProduct;
use App\Models\MetalAlloy;
use App\Models\Staff;
use App\Models\Supplier;
use App\Models\Weighbridge;
use App\Services\AuditService;
use App\Services\StaffAccountService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MasterDataController extends Controller
{
    private function definition(string $type): array
    {
        return match ($type) {
            'customers' => ['title' => 'Customers', 'singular' => 'Customer', 'model' => Customer::class, 'subtitle' => 'Maintain customer names and contact details.', 'fields' => [
                'name' => ['label' => 'Customer name', 'type' => 'text', 'required' => true],
                'phone' => ['label' => 'Phone number', 'type' => 'tel', 'required' => true],
            ]],
            'dross-types' => ['title' => 'Dross Types', 'singular' => 'Dross Type', 'model' => DrossType::class, 'subtitle' => 'Standard types used by dross records and production lines.', 'fields' => [
                'name' => ['label' => 'Type name', 'type' => 'text', 'required' => true],
            ]],
            'dross' => ['title' => 'Dross', 'singular' => 'Dross', 'model' => DrossItem::class, 'with' => ['drossType'], 'subtitle' => 'Maintain dross names and type-wise grouping.', 'fields' => [
                'name' => ['label' => 'Dross name', 'type' => 'text', 'required' => true],
                'dross_type_id' => ['label' => 'Dross type', 'type' => 'select', 'required' => true, 'options' => DrossType::where('is_active', true)->orderBy('name')->pluck('name', 'id')],
            ]],
            'mother-coils' => ['title' => 'Mother Coil Products', 'singular' => 'Mother Coil Product', 'model' => MotherCoilProduct::class, 'subtitle' => 'Products available to production lines and stock.', 'fields' => [
                'name' => ['label' => 'Product name', 'type' => 'text', 'required' => true],
            ]],
            'weighbridges' => ['title' => 'Create Weighbridge', 'singular' => 'Weighbridge', 'model' => Weighbridge::class, 'subtitle' => 'Maintain weighbridge names and operating areas.', 'fields' => [
                'name' => ['label' => 'Weighbridge name', 'type' => 'text', 'required' => true],
                'area' => ['label' => 'Area', 'type' => 'text', 'required' => true],
            ]],
            'metal-alloys' => ['title' => 'Metal Alloys', 'singular' => 'Metal Alloy', 'model' => MetalAlloy::class, 'subtitle' => 'Maintain alloy names and identifying codes or numbers.', 'fields' => [
                'name' => ['label' => 'Metal alloy name', 'type' => 'text', 'required' => true],
                'code_number' => ['label' => 'Code / Number', 'type' => 'text', 'required' => true],
            ]],
            'staff' => ['title' => 'Staff', 'singular' => 'Staff Member', 'model' => Staff::class, 'subtitle' => 'Team directory with secure login access to the inventory application.', 'fields' => [
                'name' => ['label' => 'Full name', 'type' => 'text', 'required' => true],
                'phone' => ['label' => 'Phone number', 'type' => 'tel', 'required' => true],
                'email' => ['label' => 'Login email', 'type' => 'email', 'required' => true],
                'designation' => ['label' => 'Role / designation', 'type' => 'text', 'required' => true],
                'employee_code' => ['label' => 'Employee code', 'type' => 'text', 'required' => false],
                'password' => ['label' => 'Login password', 'type' => 'password', 'required' => true, 'show_in_table' => false, 'show_in_payload' => false],
            ]],
            'suppliers' => ['title' => 'Suppliers', 'singular' => 'Supplier', 'model' => Supplier::class, 'subtitle' => 'Maintain supplier names and phone numbers.', 'fields' => [
                'name' => ['label' => 'Supplier name', 'type' => 'text', 'required' => true],
                'phone' => ['label' => 'Phone number', 'type' => 'tel', 'required' => true],
            ]],
            default => abort(404),
        };
    }

    public function index(Request $request, string $type)
    {
        $definition = $this->definition($type);
        $query = $definition['model']::query();
        if (! empty($definition['with'])) $query->with($definition['with']);
        if ($request->filled('search')) $query->where('name', 'like', '%'.$request->search.'%');
        $records = $query->latest()->paginate(12)->withQueryString();
        return view('masters.index', compact('definition', 'records', 'type'));
    }

    public function store(Request $request, string $type)
    {
        $definition = $this->definition($type);
        $data = $request->validate($this->rules($definition, $type));
        $data['is_active'] = $request->boolean('is_active', true);
        $record = $type === 'staff'
            ? StaffAccountService::create($data, $request->boolean('is_active', true))
            : $definition['model']::create(array_merge($data, ['is_active' => $request->boolean('is_active', true)]));
        AuditService::record('created', $record, ['name' => $record->name]);
        return redirect()->route('masters.index', $type)->with('success', $definition['singular'].' created successfully.')
            ->with('reopen_create', $request->save_mode === 'another');
    }

    public function update(Request $request, string $type, int $id)
    {
        $definition = $this->definition($type);
        $record = $definition['model']::findOrFail($id);
        $data = $request->validate($this->rules($definition, $type, $id));
        if ($type === 'staff') {
            $record = StaffAccountService::update($record, $data, $request->boolean('is_active'));
        } else {
            $data['is_active'] = $request->boolean('is_active');
            $record->update($data);
        }
        AuditService::record('updated', $record, ['name' => $record->name]);
        return redirect()->route('masters.index', $type)->with('success', $definition['singular'].' updated successfully.');
    }

    public function destroy(string $type, int $id)
    {
        $definition = $this->definition($type);
        $record = $definition['model']::findOrFail($id);
        if ($type === 'staff') StaffAccountService::deactivateLogin($record);
        try {
            $record->delete();
            AuditService::record('deleted', $record, ['name' => $record->name]);
            return back()->with('success', $definition['singular'].' deleted.');
        } catch (QueryException) {
            $record->update(['is_active' => false]);
            AuditService::record('deactivated', $record, ['name' => $record->name]);
            return back()->with('success', $definition['singular'].' is linked to records and was deactivated instead.');
        }
    }

    private function rules(array $definition, string $type, ?int $id = null): array
    {
        if ($type === 'staff') {
            $userId = $id ? Staff::with('user')->find($id)?->user?->id : null;
            $needsPassword = ! $id || ! Staff::with('user')->find($id)?->user;
            return [
                'name' => ['required', 'string', 'min:2', 'max:120'],
                'phone' => ['required', 'string', 'max:120'],
                'email' => ['required', 'email', 'max:120', Rule::unique('staff', 'email')->ignore($id), Rule::unique('users', 'email')->ignore($userId)],
                'designation' => ['required', 'string', 'max:120'],
                'employee_code' => ['nullable', 'string', 'max:120', Rule::unique('staff', 'employee_code')->ignore($id)],
                'password' => [$needsPassword ? 'required' : 'nullable', 'string', 'min:8', 'max:72'],
            ];
        }

        $table = (new $definition['model'])->getTable();
        $rules = [];
        foreach ($definition['fields'] as $name => $field) {
            $fieldRules = [$field['required'] ? 'required' : 'nullable'];
            $fieldRules[] = $field['type'] === 'tel' ? 'string' : ($field['type'] === 'select' ? 'integer' : 'string');
            $fieldRules[] = 'max:'.($field['type'] === 'textarea' ? 1000 : 120);
            if ($name === 'name' || in_array($name, ['employee_code', 'gst_number', 'code_number'], true)) {
                $fieldRules[] = Rule::unique($table, $name)->ignore($id);
            }
            if ($name === 'dross_type_id') $fieldRules[] = 'exists:dross_types,id';
            $rules[$name] = $fieldRules;
        }
        return $rules;
    }
}
