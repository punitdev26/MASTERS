<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('weighbridges', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('area');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('metal_alloys', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('code_number')->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('metal_alloys');
        Schema::dropIfExists('weighbridges');
    }
};
