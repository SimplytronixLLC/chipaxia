<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_quotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sourcing_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('status', 32)->default('draft')->index();
            $table->string('currency', 3)->default('USD');
            $table->date('valid_until');
            $table->string('customer_company', 150);
            $table->string('customer_name', 150);
            $table->string('customer_email', 255);
            $table->string('country_code', 2);
            $table->text('payment_terms')->nullable();
            $table->text('delivery_terms')->nullable();
            $table->unsignedBigInteger('erp_proposal_id')->nullable()->unique();
            $table->string('erp_reference')->nullable();
            $table->unsignedInteger('revision')->default(1);
            $table->timestamps();
        });
        Schema::create('sales_quotation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_quotation_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position');
            $table->string('part_number', 150);
            $table->string('manufacturer', 150);
            $table->unsignedInteger('quantity');
            $table->string('date_code', 80);
            $table->string('lead_time', 100);
            $table->string('part_condition', 100);
            $table->string('supplier_reference', 150)->nullable();
            $table->unsignedBigInteger('unit_cost_scaled');
            $table->unsignedBigInteger('unit_price_scaled');
            $table->timestamps();
            $table->unique(['sales_quotation_id', 'position']);
        });
        Schema::create('sales_quotation_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_quotation_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('event', 64);
            $table->text('details')->nullable();
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_quotation_events');
        Schema::dropIfExists('sales_quotation_lines');
        Schema::dropIfExists('sales_quotations');
    }
};
