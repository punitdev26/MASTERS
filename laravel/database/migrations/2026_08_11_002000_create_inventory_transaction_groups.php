<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('inventory_transaction_groups', function (Blueprint $table) {
            $table->id();
            $table->string('transaction_id', 100)->unique();
            $table->string('status', 20)->default('active');
            $table->text('remarks')->nullable();
            $table->timestamp('started_at');
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'started_at']);
        });

        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->foreignId('transaction_group_id')->nullable()->after('id')
                ->constrained('inventory_transaction_groups')->nullOnDelete();
            $table->index(['transaction_group_id', 'transaction_date']);
        });
    }

    public function down(): void
    {
        Schema::table('inventory_transactions', function (Blueprint $table) {
            $table->dropForeign(['transaction_group_id']);
            $table->dropIndex(['transaction_group_id', 'transaction_date']);
            $table->dropColumn('transaction_group_id');
        });

        Schema::dropIfExists('inventory_transaction_groups');
    }
};
