<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\DrossItem;
use App\Models\DrossType;
use App\Models\MetalAlloy;
use App\Models\MotherCoilProduct;
use App\Models\Staff;
use App\Models\Supplier;
use App\Models\Weighbridge;
use App\Services\AuditService;
use App\Services\StaffAccountService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MasterController extends Controller
{
    public function index(Request $request, string $type)
    {
        $definition = $this->definition($type); $data = $request->validate(['search' => ['nullable','string','max:100'], 'per_page' => ['nullable','integer','between:1,100']]);
        $query = $definition['model']::query(); if ($type === 'dross') $query->with('drossType');
        if (! empty($data['search'])) $query->where('name', 'like', '%'.$data['search'].'%');
        return response()->json($query->latest()->paginate($data['per_page'] ?? 20));
    }
    public function show(string $type, int $id)
    {
        $definition = $this->definition($type); $query = $definition['model']::query(); if ($type === 'dross') $query->with('drossType');
        return response()->json(['data' => $query->findOrFail($id)]);
    }
    public function store(Request $request, string $type)
    {
        $definition = $this->definition($type); $data = $request->validate($this->rules($definition)); $data['is_active'] = $request->boolean('is_active', true);
        $record = $type === 'staff'
            ? StaffAccountService::create($data, $request->boolean('is_active', true))
            : $definition['model']::create(array_merge($data, ['is_active' => $request->boolean('is_active', true)]));
        AuditService::record('created', $record, ['name' => $record->name, 'source' => 'api']);
        if ($type === 'dross') $record->load('drossType');
        return response()->json(['message' => $definition['label'].' created.', 'data' => $record], 201);
    }
    public function update(Request $request, string $type, int $id)
    {
        $definition = $this->definition($type); $record = $definition['model']::findOrFail($id);
        $data = $request->validate($this->rules($definition, $id));
        if ($type === 'staff') $record = StaffAccountService::update($record, $data, $request->boolean('is_active'));
        else { $data['is_active'] = $request->boolean('is_active'); $record->update($data); }
        AuditService::record('updated', $record, ['name' => $record->name, 'source' => 'api']); if ($type === 'dross') $record->load('drossType');
        return response()->json(['message' => $definition['label'].' updated.', 'data' => $record]);
    }
    public function destroy(string $type, int $id)
    {
        $definition = $this->definition($type); $record = $definition['model']::findOrFail($id);
        if ($type === 'staff') StaffAccountService::deactivateLogin($record);
        try { $record->delete(); AuditService::record('deleted', $record, ['name' => $record->name, 'source' => 'api']); return response()->json(['message' => $definition['label'].' deleted.']); }
        catch (QueryException) { $record->update(['is_active' => false]); AuditService::record('deactivated', $record, ['name' => $record->name, 'source' => 'api']); return response()->json(['message' => $definition['label'].' is linked to records and was deactivated instead.']); }
    }
    private function definition(string $type): array
    {
        return match ($type) {
            'customers' => ['model'=>Customer::class,'label'=>'Customer','fields'=>['name'=>'text','phone'=>'text']],
            'dross-types' => ['model'=>DrossType::class,'label'=>'Dross type','fields'=>['name'=>'text']],
            'dross' => ['model'=>DrossItem::class,'label'=>'Dross','fields'=>['name'=>'text','dross_type_id'=>'dross_type']],
            'mother-coils' => ['model'=>MotherCoilProduct::class,'label'=>'Mother coil product','fields'=>['name'=>'text']],
            'staff' => ['model'=>Staff::class,'label'=>'Staff member','fields'=>['name'=>'text','phone'=>'text','email'=>'email','designation'=>'text','employee_code'=>'optional','password'=>'password']],
            'suppliers' => ['model'=>Supplier::class,'label'=>'Supplier','fields'=>['name'=>'text','phone'=>'text']],
            'weighbridges' => ['model'=>Weighbridge::class,'label'=>'Weighbridge','fields'=>['name'=>'text','area'=>'text']],
            'metal-alloys' => ['model'=>MetalAlloy::class,'label'=>'Metal alloy','fields'=>['name'=>'text','code_number'=>'text']],
            default => abort(404, 'Unknown master-data type.'),
        };
    }
    private function rules(array $definition, ?int $id = null): array
    {
        if ($definition['model'] === Staff::class) {
            $staff = $id ? Staff::with('user')->find($id) : null;
            return [
                'name' => ['required','string','min:2','max:120'],
                'phone' => ['required','string','max:120'],
                'email' => ['required','email','max:120',Rule::unique('staff','email')->ignore($id),Rule::unique('users','email')->ignore($staff?->user?->id)],
                'designation' => ['required','string','max:120'],
                'employee_code' => ['nullable','string','max:120',Rule::unique('staff','employee_code')->ignore($id)],
                'password' => [(! $id || ! $staff?->user) ? 'required' : 'nullable','string','min:8','max:72'],
                'is_active' => ['sometimes','boolean'],
            ];
        }

        $table = (new $definition['model'])->getTable(); $rules = [];
        foreach ($definition['fields'] as $name => $type) {
            $field = [$type === 'optional' ? 'nullable' : 'required', $type === 'dross_type' ? 'integer' : 'string', 'max:120'];
            if ($name === 'name' || in_array($name, ['employee_code','code_number'], true)) $field[] = Rule::unique($table, $name)->ignore($id);
            if ($name === 'dross_type_id') $field[] = 'exists:dross_types,id'; $rules[$name] = $field;
        }
        $rules['is_active'] = ['sometimes','boolean']; return $rules;
    }
}
