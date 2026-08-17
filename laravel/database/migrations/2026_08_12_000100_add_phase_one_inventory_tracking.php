<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->string('source_module', 50)->nullable()->after('movement_type');
            $table->index(['source_module', 'transaction_date']);
        });

        Schema::table('weighbridge_entries', function (Blueprint $table) {
            $table->boolean('inventory_posting_required')->default(true)->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('weighbridge_entries', function (Blueprint $table) {
            $table->dropColumn('inventory_posting_required');
        });

        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->dropIndex(['source_module', 'transaction_date']);
            $table->dropColumn('source_module');
        });
    }
};
