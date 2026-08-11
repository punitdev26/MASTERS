<?php

namespace App\Http\Controllers;

use App\Models\BabyCoilProduct;
use App\Services\AuditService;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class BabyCoilProductController extends Controller
{
    public function index(Request $request)
    {
        $products = BabyCoilProduct::with('parameters')->when($request->search, fn ($q, $search) => $q->where('name', 'like', "%{$search}%"))->latest()->paginate(12)->withQueryString();
        return view('baby-products.index', compact('products'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $product = DB::transaction(function () use ($data, $request) {
            $product = BabyCoilProduct::create(['name' => $data['name'], 'is_active' => $request->boolean('is_active', true)]);
            $this->syncParameters($product, $data['parameters'] ?? []);
            return $product;
        });
        AuditService::record('created', $product, ['name' => $product->name]);
        return redirect()->route('baby-products.index')->with('success', 'Baby coil product created successfully.')
            ->with('reopen_create', $request->save_mode === 'another');
    }

    public function update(Request $request, BabyCoilProduct $babyProduct)
    {
        $data = $this->validated($request, $babyProduct->id);
        DB::transaction(function () use ($data, $request, $babyProduct) {
            $babyProduct->update(['name' => $data['name'], 'is_active' => $request->boolean('is_active')]);
            $babyProduct->parameters()->delete();
            $this->syncParameters($babyProduct, $data['parameters'] ?? []);
        });
        AuditService::record('updated', $babyProduct, ['name' => $babyProduct->name]);
        return redirect()->route('baby-products.index')->with('success', 'Baby coil product updated successfully.');
    }

    public function destroy(BabyCoilProduct $babyProduct)
    {
        try {
            $babyProduct->delete();
            AuditService::record('deleted', $babyProduct, ['name' => $babyProduct->name]);
            return back()->with('success', 'Baby coil product deleted.');
        } catch (QueryException) {
            $babyProduct->update(['is_active' => false]);
            return back()->with('success', 'Linked product was deactivated instead of deleted.');
        }
    }

    private function validated(Request $request, ?int $id = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:100', Rule::unique('baby_coil_products')->ignore($id)],
            'parameters' => ['nullable', 'array'],
            'parameters.*.name' => ['required_with:parameters.*.value', 'string', 'max:80', 'distinct'],
            'parameters.*.value' => ['required_with:parameters.*.name', 'string', 'max:100'],
            'parameters.*.unit' => ['nullable', 'string', 'max:30'],
        ]);
    }

    private function syncParameters(BabyCoilProduct $product, array $parameters): void
    {
        foreach ($parameters as $parameter) {
            if (! empty($parameter['name']) && ! empty($parameter['value'])) {
                $product->parameters()->create($parameter);
            }
        }
    }
}
