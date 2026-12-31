<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_offer_records', function (Blueprint $table) {
            $table->id();
            $table->uuid('external_key')->unique();
            $table->foreignId('sourcing_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('supplier_reference', 150);
            $table->string('supplier_quote_reference', 150)->nullable();
            $table->string('part_number', 150);
            $table->string('manufacturer', 150);
            $table->unsignedInteger('requested_quantity');
            $table->unsignedInteger('available_quantity');
            $table->string('date_code', 80);
            $table->string('lead_time', 100);
            $table->string('part_condition', 100);
            $table->string('currency', 3)->default('USD');
            $table->unsignedBigInteger('unit_cost_scaled');
            $table->string('sync_status', 32)->default('pending')->index();
            $table->unsignedBigInteger('erp_supplier_id')->nullable();
            $table->unsignedBigInteger('erp_proposal_id')->nullable()->unique();
            $table->unsignedBigInteger('erp_line_id')->nullable();
            $table->string('erp_reference', 150)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->text('sync_error')->nullable();
            $table->timestamps();
            $table->index(['sourcing_request_id', 'part_number']);
        });
        Schema::table('sales_quotation_lines', function (Blueprint $table) {
            $table->foreignId('supplier_offer_record_id')->nullable()->constrained('supplier_offer_records')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales_quotation_lines', function (Blueprint $table) {
            $table->dropConstrainedForeignId('supplier_offer_record_id');
        });
        Schema::dropIfExists('supplier_offer_records');
    }
};
