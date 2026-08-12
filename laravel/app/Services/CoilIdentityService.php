<?php

namespace App\Services;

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
            $parentSerial = null;
            if ($type === 'baby') {
                $parentReservation = DB::table('coil_identity_reservations')
                    ->where('record_id', $parentRecordId)
                    ->where('coil_type', 'mother')
                    ->lockForUpdate()
                    ->first();
                if (! $parentReservation) {
                    throw ValidationException::withMessages([
                        'parent_record_id' => 'The selected Mother Coil uses a legacy ID and cannot generate the new short Baby Coil ID.',
                    ]);
                }
                $parentSerial = (int) $parentReservation->serial_number;
            }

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

            $date = now()->format('dmy');
            $motherSerial = str_pad((string) ($type === 'mother' ? $serial : $parentSerial), 4, '0', STR_PAD_LEFT);
            $recordId = $type === 'mother'
                ? "{$line->code}-{$motherSerial}-{$date}"
                : "{$line->code}-{$motherSerial}-".str_pad((string) $serial, 3, '0', STR_PAD_LEFT)."-{$date}";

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
