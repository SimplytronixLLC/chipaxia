<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('quotation_email_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_quotation_id')->unique()->constrained('sales_quotations')->restrictOnDelete();
            $table->foreignId('authorized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('recipient', 254);
            $table->string('subject', 200);
            $table->text('body');
            $table->string('pdf_sha256', 64);
            $table->string('status', 32)->default('write_uncertain');
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quotation_email_deliveries');
    }
};
