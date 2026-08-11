<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('weighbridge_entries', function (Blueprint $table) {
            $table->id();
            $table->string('external_id')->nullable()->unique();
            $table->foreignId('weighbridge_id')->nullable()->constrained()->nullOnDelete();
            $table->string('receipt_number')->unique();
            $table->string('truck_number');
            $table->string('driver_name')->nullable();
            $table->string('driver_phone', 30)->nullable();
            $table->string('party_name')->nullable();
            $table->string('material_name')->nullable();
            $table->dateTime('entry_at');
            $table->dateTime('exit_at')->nullable();
            $table->decimal('gross_weight', 14, 3)->nullable();
            $table->decimal('tare_weight', 14, 3)->nullable();
            $table->decimal('net_weight', 14, 3)->nullable();
            $table->string('status', 30)->default('inside');
            $table->text('remarks')->nullable();
            $table->string('source', 30)->default('mobile_api');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'entry_at']);
            $table->index('truck_number');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('weighbridge_entries');
    }
};
