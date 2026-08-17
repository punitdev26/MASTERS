<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('baby_coil_products', function (Blueprint $table) {
            $table->boolean('manual_gross_enabled')->default(false)->after('is_active');
            $table->string('manual_gross_label', 80)->nullable()->after('manual_gross_enabled');
        });

        Schema::table('baby_coil_product_parameters', function (Blueprint $table) {
            $table->string('input_type', 20)->default('select')->after('name');
        });
    }

    public function down(): void
    {
        Schema::table('baby_coil_product_parameters', function (Blueprint $table) {
            $table->dropColumn('input_type');
        });

        Schema::table('baby_coil_products', function (Blueprint $table) {
            $table->dropColumn(['manual_gross_enabled', 'manual_gross_label']);
        });
    }
};
