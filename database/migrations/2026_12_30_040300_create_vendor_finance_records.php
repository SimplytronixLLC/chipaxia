<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_finance_records', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vendor_order_id')->constrained()->restrictOnDelete();
            $t->string('invoice_reference', 150)->unique();
            $t->unsignedBigInteger('amount_cents');
            $t->unsignedBigInteger('paid_cents')->default(0);
            $t->date('due_date')->nullable();
            $t->timestamp('verified_at');
            $t->foreignId('verified_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_finance_records');
    }
};
