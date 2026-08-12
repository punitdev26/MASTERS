<?php

namespace App\Http\Controllers;

use App\Models\DrossType;
use App\Models\MotherCoilProduct;
use App\Models\ProductionLine;
use App\Services\AuditService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ProductionLineController extends Controller
{
    public function index(Request $request)
    {
        $lines = ProductionLine::with(['motherCoilProducts', 'drossTypes'])->when($request->search, fn ($q, $search) => $q->where('name', 'like', "%{$search}%"))->latest()->paginate(12)->withQueryString();
        $motherCoils = MotherCoilProduct::where('is_active', true)->orderBy('name')->get();
        $drossTypes = DrossType::where('is_active', true)->orderBy('name')->get();

        return view('production-lines.index', compact('lines', 'motherCoils', 'drossTypes'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $line = DB::transaction(function () use ($data, $request) {
            $line = ProductionLine::create(['name' => $data['name'], 'code' => $data['code'], 'is_active' => $request->boolean('is_active', true)]);
            $line->motherCoilProducts()->sync($data['mother_coil_products']);
            $line->drossTypes()->sync($data['dross_types']);

            return $line;
        });
        AuditService::record('created', $line, ['name' => $line->name]);

        return redirect()->route('production-lines.index')->with('success', 'Production line created successfully.')
            ->with('reopen_create', $request->save_mode === 'another');
    }

    public function update(Request $request, ProductionLine $productionLine)
    {
        $data = $this->validated($request, $productionLine->id);
        if ($productionLine->code !== $data['code'] && DB::table('coil_identity_reservations')->where('production_line_id', $productionLine->id)->exists()) {
            return back()->withErrors(['code' => 'The production line ID cannot be changed after a coil ID has been generated.'])->withInput();
        }
        DB::transaction(function () use ($data, $request, $productionLine) {
            $productionLine->update(['name' => $data['name'], 'code' => $data['code'], 'is_active' => $request->boolean('is_active')]);
            $productionLine->motherCoilProducts()->sync($data['mother_coil_products']);
            $productionLine->drossTypes()->sync($data['dross_types']);
        });
        AuditService::record('updated', $productionLine, ['name' => $productionLine->name]);

        return redirect()->route('production-lines.index')->with('success', 'Production line updated successfully.');
    }

    public function destroy(ProductionLine $productionLine)
    {
        try {
            $productionLine->delete();

            return back()->with('success', 'Production line deleted.');
        } catch (QueryException) {
            $productionLine->update(['is_active' => false]);

            return back()->with('success', 'Linked production line was deactivated.');
        }
    }

    private function validated(Request $request, ?int $id = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100', Rule::unique('production_lines')->ignore($id)],
            'code' => ['required', 'string', 'min:2', 'max:12', 'regex:/^[A-Z0-9]+$/', Rule::unique('production_lines')->ignore($id)],
            'mother_coil_products' => ['required', 'array', 'min:1'],
            'mother_coil_products.*' => ['exists:mother_coil_products,id'],
            'dross_types' => ['required', 'array', 'min:1'],
            'dross_types.*' => ['exists:dross_types,id'],
        ]);
    }
}
