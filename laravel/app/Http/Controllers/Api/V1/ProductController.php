<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BabyCoilProduct;
use App\Models\ProductionLine;
use App\Models\RawMaterial;
use App\Services\AuditService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductController extends Controller
{
    public function babyIndex(Request $request)
    {
        return $this->paginated(BabyCoilProduct::with('parameters'), $request);
    }

    public function babyShow(BabyCoilProduct $product)
    {
        return response()->json(['data' => $product->load('parameters')]);
    }

    public function babyStore(Request $request)
    {
        $data = $this->babyRules($request);
        $product = DB::transaction(function () use ($data, $request) {
            $product = BabyCoilProduct::create($this->babyProductPayload($data, $request));
            $this->syncBabyParameters($product, $data['parameters'] ?? []);

            return $product;
        });
        AuditService::record('created', $product, ['name' => $product->name, 'source' => 'api']);

        return response()->json(['message' => 'Baby coil product created.', 'data' => $product->load('parameters')], 201);
    }

    public function babyUpdate(Request $request, BabyCoilProduct $product)
    {
        $data = $this->babyRules($request, $product->id);
        DB::transaction(function () use ($data, $request, $product) {
            $product->update($this->babyProductPayload($data, $request));
            $product->parameters()->delete();
            $this->syncBabyParameters($product, $data['parameters'] ?? []);
        });
        AuditService::record('updated', $product, ['name' => $product->name, 'source' => 'api']);

        return response()->json(['message' => 'Baby coil product updated.', 'data' => $product->load('parameters')]);
    }

    public function babyDestroy(BabyCoilProduct $product)
    {
        return $this->deleteOrDeactivate($product, 'Baby coil product');
    }

    public function lineIndex(Request $request)
    {
        return $this->paginated(ProductionLine::with(['motherCoilProducts', 'drossTypes']), $request);
    }

    public function lineShow(ProductionLine $line)
    {
        return response()->json(['data' => $line->load(['motherCoilProducts', 'drossTypes'])]);
    }

    public function lineStore(Request $request)
    {
        $data = $this->lineRules($request);
        $line = DB::transaction(function () use ($data, $request) {
            $line = ProductionLine::create(['name' => $data['name'], 'code' => $data['code'], 'is_active' => $request->boolean('is_active', true)]);
            $line->motherCoilProducts()->sync($data['mother_coil_products']);
            $line->drossTypes()->sync($data['dross_types']);

            return $line;
        });
        AuditService::record('created', $line, ['name' => $line->name, 'source' => 'api']);

        return response()->json(['message' => 'Production line created.', 'data' => $line->load(['motherCoilProducts', 'drossTypes'])], 201);
    }

    public function lineUpdate(Request $request, ProductionLine $line)
    {
        $data = $this->lineRules($request, $line->id);
        if ($line->code !== $data['code'] && DB::table('coil_identity_reservations')->where('production_line_id', $line->id)->exists()) {
            throw ValidationException::withMessages(['code' => 'The production line ID cannot be changed after a coil ID has been generated.']);
        }
        DB::transaction(function () use ($data, $request, $line) {
            $line->update(['name' => $data['name'], 'code' => $data['code'], 'is_active' => $request->boolean('is_active')]);
            $line->motherCoilProducts()->sync($data['mother_coil_products']);
            $line->drossTypes()->sync($data['dross_types']);
        });
        AuditService::record('updated', $line, ['name' => $line->name, 'source' => 'api']);

        return response()->json(['message' => 'Production line updated.', 'data' => $line->load(['motherCoilProducts', 'drossTypes'])]);
    }

    public function lineDestroy(ProductionLine $line)
    {
        return $this->deleteOrDeactivate($line, 'Production line');
    }

    public function materialIndex(Request $request)
    {
        return $this->paginated(RawMaterial::with('variants'), $request);
    }

    public function materialShow(RawMaterial $material)
    {
        return response()->json(['data' => $material->load('variants')]);
    }

    public function materialStore(Request $request)
    {
        $data = $this->materialRules($request);
        $material = DB::transaction(function () use ($data, $request) {
            $material = RawMaterial::create(['name' => $data['name'], 'is_active' => $request->boolean('is_active', true)]);
            foreach ($data['variants'] as $variant) {
                $material->variants()->create(['name' => $variant, 'is_active' => true]);
            }

return $material;
        });
        AuditService::record('created', $material, ['name' => $material->name, 'source' => 'api']);

        return response()->json(['message' => 'Raw material created.', 'data' => $material->load('variants')], 201);
    }

    public function materialUpdate(Request $request, RawMaterial $material)
    {
        $data = $this->materialRules($request, $material->id);
        DB::transaction(function () use ($data, $request, $material) {
            $material->update(['name' => $data['name'], 'is_active' => $request->boolean('is_active')]);
            $material->variants()->delete();
            foreach ($data['variants'] as $variant) {
                $material->variants()->create(['name' => $variant, 'is_active' => true]);
            }
        });
        AuditService::record('updated', $material, ['name' => $material->name, 'source' => 'api']);

        return response()->json(['message' => 'Raw material updated.', 'data' => $material->load('variants')]);
    }

    public function materialDestroy(RawMaterial $material)
    {
        return $this->deleteOrDeactivate($material, 'Raw material');
    }

    private function paginated($query, Request $request)
    {
        $data = $request->validate(['search' => ['nullable', 'string', 'max:100'], 'per_page' => ['nullable', 'integer', 'between:1,100']]);
        if (! empty($data['search'])) {
            $query->where('name', 'like', '%'.$data['search'].'%');
        }

        return response()->json($query->latest()->paginate($data['per_page'] ?? 20));
    }

    private function babyRules(Request $request, ?int $id = null): array
    {
        return $request->validate(['name' => ['required', 'string', 'min:2', 'max:100', Rule::unique('baby_coil_products')->ignore($id)], 'is_active' => ['sometimes', 'boolean'],
            'manual_gross_enabled' => ['sometimes', 'boolean'], 'manual_gross_label' => ['nullable', 'string', 'max:80'],
            'parameters' => ['nullable', 'array'], 'parameters.*.name' => ['required_with:parameters.*.value,parameters.*.input_type', 'string', 'max:80', 'distinct'],
            'parameters.*.input_type' => ['nullable', Rule::in(['select', 'manual'])],
            'parameters.*.value' => ['nullable', 'string', 'max:100'], 'parameters.*.unit' => ['nullable', 'string', 'max:30']]);
    }

    private function babyProductPayload(array $data, Request $request): array
    {
        $manualGross = $request->boolean('manual_gross_enabled');

        return ['name' => $data['name'], 'is_active' => $request->boolean('is_active', true),
            'manual_gross_enabled' => $manualGross, 'manual_gross_label' => $manualGross ? ($data['manual_gross_label'] ?: 'Packing Weight') : null];
    }

    private function syncBabyParameters(BabyCoilProduct $product, array $parameters): void
    {
        foreach ($parameters as $parameter) {
            $name = trim((string) ($parameter['name'] ?? ''));
            $type = ($parameter['input_type'] ?? 'select') === 'manual' ? 'manual' : 'select';
            $value = trim((string) ($parameter['value'] ?? ''));
            if ($name !== '' && ($type === 'manual' || $value !== '')) {
                $product->parameters()->create(['name' => $name, 'input_type' => $type, 'value' => $type === 'manual' ? '' : $value, 'unit' => $parameter['unit'] ?? null]);
            }
        }
    }

    private function lineRules(Request $request, ?int $id = null): array
    {
        $request->merge(['code' => strtoupper(trim((string) $request->input('code')))]);

        return $request->validate(['name' => ['required', 'string', 'min:2', 'max:100', Rule::unique('production_lines')->ignore($id)],
            'code' => ['required', 'string', 'min:2', 'max:12', 'regex:/^[A-Z0-9]+$/', Rule::unique('production_lines')->ignore($id)], 'is_active' => ['sometimes', 'boolean'],
            'mother_coil_products' => ['required', 'array', 'min:1'], 'mother_coil_products.*' => ['integer', 'exists:mother_coil_products,id'],
            'dross_types' => ['required', 'array', 'min:1'], 'dross_types.*' => ['integer', 'exists:dross_types,id']]);
    }

    private function materialRules(Request $request, ?int $id = null): array
    {
        return $request->validate(['name' => ['required', 'string', 'min:2', 'max:100', Rule::unique('raw_materials')->ignore($id)], 'is_active' => ['sometimes', 'boolean'],
            'variants' => ['required', 'array', 'min:1'], 'variants.*' => ['required', 'string', 'max:100', 'distinct']]);
    }

    private function deleteOrDeactivate($record, string $label)
    {
        try {
            $record->delete();
            AuditService::record('deleted', $record, ['name' => $record->name, 'source' => 'api']);

            return response()->json(['message' => $label.' deleted.']);
        } catch (QueryException) {
            $record->update(['is_active' => false]);
            AuditService::record('deactivated', $record, ['name' => $record->name, 'source' => 'api']);

            return response()->json(['message' => $label.' is linked to records and was deactivated instead.']);
        }
    }
}
