<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->foreignId('weighbridge_entry_id')->nullable()->after('reference_number')->constrained('weighbridge_entries')->nullOnDelete();
            $table->string('invoice_number')->nullable()->after('weighbridge_entry_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->dropForeign(['weighbridge_entry_id']);
            $table->dropIndex(['invoice_number']);
            $table->dropColumn(['weighbridge_entry_id', 'invoice_number']);
        });
    }
};
