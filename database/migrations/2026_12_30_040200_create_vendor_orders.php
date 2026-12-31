<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_orders', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vendor_response_id')->unique()->constrained()->restrictOnDelete();
            $t->string('erp_order_reference', 150)->unique();
            $t->unsignedInteger('quantity');
            $t->string('status', 24)->default('issued');
            $t->string('carrier', 100)->nullable();
            $t->string('tracking_number', 150)->nullable();
            $t->string('inspection_status', 24)->default('pending');
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->timestamps();
        });
        Schema::create('vendor_order_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vendor_order_id')->constrained()->restrictOnDelete();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->string('event', 40);
            $t->text('details')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_order_events');
        Schema::dropIfExists('vendor_orders');
    }
};
