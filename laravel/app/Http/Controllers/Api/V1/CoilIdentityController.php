<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\InventoryTransaction;
use App\Models\ProductionLine;
use App\Services\CoilIdentityService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CoilIdentityController extends Controller
{
    public function reserve(Request $request, CoilIdentityService $identities)
    {
        $data = $request->validate([
            'production_line_id' => ['required', 'integer', 'exists:production_lines,id'],
            'coil_type' => ['required', Rule::in(['mother', 'baby'])],
            'parent_record_id' => ['nullable', 'string', 'max:100'],
        ]);
        $line = ProductionLine::findOrFail($data['production_line_id']);
        $parent = $data['parent_record_id'] ?? null;

        if ($data['coil_type'] === 'baby') {
            if (! $parent) {
                throw ValidationException::withMessages(['parent_record_id' => 'Select the Mother Coil ID used to create this baby coil.']);
            }
            $mother = InventoryTransaction::query()
                ->where('record_id', $parent)
                ->where('stock_category', 'mother_coil')
                ->whereIn('movement_type', ['inward', 'produced'])
                ->first();
            if (! $mother || (int) $mother->production_line_id !== (int) $line->id) {
                throw ValidationException::withMessages(['parent_record_id' => 'The selected Mother Coil ID does not belong to this production line.']);
            }
            $alreadyConverted = InventoryTransaction::query()
                ->where('stock_category', 'baby_product')
                ->where('parent_record_id', $parent)
                ->exists();
            $activeReservation = DB::table('coil_identity_reservations')
                ->where('coil_type', 'baby')
                ->where('parent_record_id', $parent)
                ->whereNull('consumed_at')
                ->exists();
            if ($alreadyConverted || $activeReservation) {
                throw ValidationException::withMessages(['parent_record_id' => 'This Mother Coil ID has already been converted or has an active Baby Coil ID reservation.']);
            }
        } else {
            $parent = null;
        }

        return response()->json([
            'message' => 'Coil ID reserved successfully.',
            'data' => $identities->reserve($line, $data['coil_type'], $parent, $request->user()),
        ], 201);
    }
}
