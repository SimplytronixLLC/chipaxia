<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_supplier_mappings', function (Blueprint $table) {
            $table->id();
            $table->string('supplier_reference', 150)->unique();
            $table->unsignedBigInteger('erp_supplier_id')->unique();
            $table->string('erp_supplier_code', 50)->unique();
            $table->string('supplier_name', 255);
            $table->boolean('active')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_supplier_mappings');
    }
};
