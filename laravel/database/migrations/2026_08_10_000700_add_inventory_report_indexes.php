<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->index(['stock_category', 'movement_type', 'transaction_date'], 'inventory_category_movement_date_idx');
            $table->index(['movement_type', 'transaction_date'], 'inventory_movement_date_idx');
            $table->index(['created_by', 'transaction_date'], 'inventory_creator_date_idx');
        });
    }

    public function down(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->dropIndex('inventory_category_movement_date_idx');
            $table->dropIndex('inventory_movement_date_idx');
            $table->dropIndex('inventory_creator_date_idx');
        });
    }
};
