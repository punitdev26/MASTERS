<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->decimal('gross_weight', 14, 3)->nullable()->after('quantity');
            $table->decimal('tare_weight', 14, 3)->nullable()->after('gross_weight');
            $table->decimal('net_weight', 14, 3)->nullable()->after('tare_weight');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->dropColumn(['gross_weight', 'tare_weight', 'net_weight']);
        });
    }
};
