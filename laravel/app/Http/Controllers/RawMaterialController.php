<?php

namespace App\Http\Controllers;

use App\Models\RawMaterial;
use App\Services\AuditService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class RawMaterialController extends Controller
{
    public function index(Request $request)
    {
        $materials = RawMaterial::with('variants')->when($request->search, fn ($q, $search) => $q->where('name', 'like', "%{$search}%"))->latest()->paginate(12)->withQueryString();
        return view('raw-materials.index', compact('materials'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $material = DB::transaction(function () use ($data, $request) {
            $material = RawMaterial::create(['name' => $data['name'], 'is_active' => $request->boolean('is_active', true)]);
            foreach ($data['variants'] as $variant) $material->variants()->create(['name' => $variant, 'is_active' => true]);
            return $material;
        });
        AuditService::record('created', $material, ['name' => $material->name]);
        return redirect()->route('raw-materials.index')->with('success', 'Raw material created successfully.')
            ->with('reopen_create', $request->save_mode === 'another');
    }

    public function update(Request $request, RawMaterial $rawMaterial)
    {
        $data = $this->validated($request, $rawMaterial->id);
        DB::transaction(function () use ($data, $request, $rawMaterial) {
            $rawMaterial->update(['name' => $data['name'], 'is_active' => $request->boolean('is_active')]);
            $rawMaterial->variants()->delete();
            foreach ($data['variants'] as $variant) $rawMaterial->variants()->create(['name' => $variant, 'is_active' => true]);
        });
        AuditService::record('updated', $rawMaterial, ['name' => $rawMaterial->name]);
        return redirect()->route('raw-materials.index')->with('success', 'Raw material updated successfully.');
    }

    public function destroy(RawMaterial $rawMaterial)
    {
        try {
            $rawMaterial->delete();
            return back()->with('success', 'Raw material deleted.');
        } catch (QueryException) {
            $rawMaterial->update(['is_active' => false]);
            return back()->with('success', 'Linked raw material was deactivated.');
        }
    }

    private function validated(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100', Rule::unique('raw_materials')->ignore($id)],
            'variants' => ['required', 'array', 'min:1'],
            'variants.*' => ['required', 'string', 'max:100', 'distinct'],
        ]);
    }
}
