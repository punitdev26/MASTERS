<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('production_lines', function (Blueprint $table) {
            $table->string('code', 12)->nullable()->unique()->after('name');
        });

        DB::table('production_lines')->orderBy('id')->each(function ($line) {
            DB::table('production_lines')->where('id', $line->id)->update([
                'code' => 'PL'.str_pad((string) $line->id, 2, '0', STR_PAD_LEFT),
            ]);
        });

        Schema::create('coil_id_sequences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('production_line_id')->constrained()->cascadeOnDelete();
            $table->string('coil_type', 10);
            $table->unsignedBigInteger('last_serial')->default(0);
            $table->timestamps();
            $table->unique(['production_line_id', 'coil_type']);
        });

        Schema::create('coil_identity_reservations', function (Blueprint $table) {
            $table->id();
            $table->string('record_id', 100)->unique();
            $table->foreignId('production_line_id')->constrained()->restrictOnDelete();
            $table->string('coil_type', 10);
            $table->unsignedBigInteger('serial_number');
            $table->string('parent_record_id', 100)->nullable()->index();
            $table->foreignId('reserved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();
            $table->unique(['production_line_id', 'coil_type', 'serial_number'], 'coil_reservation_serial_unique');
        });

        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->string('parent_record_id', 100)->nullable()->index()->after('record_id');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->dropIndex(['parent_record_id']);
            $table->dropColumn('parent_record_id');
        });
        Schema::dropIfExists('coil_identity_reservations');
        Schema::dropIfExists('coil_id_sequences');
        Schema::table('production_lines', function (Blueprint $table) {
            $table->dropUnique(['code']);
            $table->dropColumn('code');
        });
    }
};
