<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('part_id')->constrained()->cascadeOnDelete();
            $table->string('lot_code')->unique();
            $table->string('supplier_code');
            $table->string('source_type')->index();
            $table->string('region')->nullable();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('moq')->default(1);
            $table->decimal('unit_price', 10, 4);
            $table->string('currency', 3)->default('USD');
            $table->string('date_code')->nullable();
            $table->string('condition')->default('factory_sealed');
            $table->unsignedInteger('lead_time_days')->default(0);
            $table->string('verification_level')->default('authenticated');
            $table->json('certifications')->nullable();
            $table->boolean('is_verified')->default(true);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['part_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_offers');
    }
};
