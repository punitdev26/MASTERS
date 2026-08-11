<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('baby_coil_products', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('baby_coil_product_parameters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('baby_coil_product_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('value');
            $table->string('unit')->nullable();
            $table->timestamps();
            $table->unique(['baby_coil_product_id', 'name']);
        });

        Schema::create('customers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('phone');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('dross_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('dross_items', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->foreignId('dross_type_id')->constrained()->restrictOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('mother_coil_products', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('production_lines', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('mother_coil_product_production_line', function (Blueprint $table) {
            $table->foreignId('mother_coil_product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('production_line_id')->constrained()->cascadeOnDelete();
            $table->primary(['mother_coil_product_id', 'production_line_id']);
        });

        Schema::create('dross_type_production_line', function (Blueprint $table) {
            $table->foreignId('dross_type_id')->constrained()->cascadeOnDelete();
            $table->foreignId('production_line_id')->constrained()->cascadeOnDelete();
            $table->primary(['dross_type_id', 'production_line_id']);
        });

        Schema::create('raw_materials', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('raw_material_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('raw_material_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['raw_material_id', 'name']);
        });

        Schema::create('staff', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone');
            $table->string('designation');
            $table->string('employee_code')->nullable()->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('phone');
            $table->string('contact_person')->nullable();
            $table->string('gst_number')->nullable()->unique();
            $table->text('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('inventory_transactions', function (Blueprint $table) {
            $table->id();
            $table->date('transaction_date');
            $table->string('reference_number')->unique();
            $table->string('stock_category');
            $table->unsignedBigInteger('item_id');
            $table->foreignId('production_line_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('movement_type');
            $table->decimal('quantity', 14, 3);
            $table->string('unit', 20)->default('kg');
            $table->text('remarks')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['stock_category', 'item_id']);
            $table->index(['transaction_date', 'production_line_id']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->string('entity_type');
            $table->unsignedBigInteger('entity_id')->nullable();
            $table->json('details')->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->timestamps();
            $table->index(['entity_type', 'entity_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('inventory_transactions');
        Schema::dropIfExists('suppliers');
        Schema::dropIfExists('staff');
        Schema::dropIfExists('raw_material_variants');
        Schema::dropIfExists('raw_materials');
        Schema::dropIfExists('dross_type_production_line');
        Schema::dropIfExists('mother_coil_product_production_line');
        Schema::dropIfExists('production_lines');
        Schema::dropIfExists('mother_coil_products');
        Schema::dropIfExists('dross_items');
        Schema::dropIfExists('dross_types');
        Schema::dropIfExists('customers');
        Schema::dropIfExists('baby_coil_product_parameters');
        Schema::dropIfExists('baby_coil_products');
    }
};
