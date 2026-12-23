<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('request_quotes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sourcing_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('stock_offer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('supplier_code');
            $table->string('source_type')->default('oem_excess');
            $table->unsignedInteger('quantity_available');
            $table->decimal('unit_price', 10, 4);
            $table->unsignedInteger('lead_time_days')->default(0);
            $table->string('date_code')->nullable();
            $table->boolean('is_verified')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('request_quotes');
    }
};
