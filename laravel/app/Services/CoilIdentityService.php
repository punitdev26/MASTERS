<?php

namespace App\Services;

use App\Models\InventoryTransaction;
use App\Models\ProductionLine;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CoilIdentityService
{
    public function reserve(ProductionLine $line, string $type, ?string $parentRecordId, ?User $user): array
    {
        if (! $line->code) {
            throw ValidationException::withMessages(['production_line_id' => 'Assign a production line ID before generating coil labels.']);
        }

        return DB::transaction(function () use ($line, $type, $parentRecordId, $user) {
            if ($type === 'baby') {
                $parentExists = InventoryTransaction::query()
                    ->where('record_id', $parentRecordId)
                    ->where('stock_category', 'mother_coil')
                    ->whereIn('movement_type', ['inward', 'produced'])
                    ->exists();
                if (! $parentExists) {
                    throw ValidationException::withMessages([
                        'parent_record_id' => 'Select a valid Mother Coil ID before generating the Baby Coil ID.',
                    ]);
                }
            }

            $date = now()->format('ymd');
            DB::table('coil_id_sequences')->insertOrIgnore([
                'production_line_id' => $line->id,
                'coil_type' => $type,
                'last_serial' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $sequence = DB::table('coil_id_sequences')
                ->where('production_line_id', $line->id)
                ->where('coil_type', $type)
                ->lockForUpdate()
                ->first();
            $serial = ((int) $sequence->last_serial) + 1;
            DB::table('coil_id_sequences')->where('id', $sequence->id)->update([
                'last_serial' => $serial,
                'updated_at' => now(),
            ]);

            $serialText = $type === 'mother' ? str_pad((string) $serial, 3, '0', STR_PAD_LEFT) : (string) $serial;
            $recordId = $type === 'mother'
                ? "{$line->code}{$date}{$serialText}"
                : "{$parentRecordId}B{$serialText}";

            DB::table('coil_identity_reservations')->insert([
                'record_id' => $recordId,
                'production_line_id' => $line->id,
                'coil_type' => $type,
                'serial_number' => $serial,
                'parent_record_id' => $parentRecordId,
                'reserved_by' => $user?->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return ['record_id' => $recordId, 'serial_number' => $serial, 'date' => $date];
        }, 3);
    }
}
