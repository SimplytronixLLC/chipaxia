<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('distributor_inventory', function (Blueprint $table) {
            $table->foreignId('part_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->unsignedBigInteger('quantity')->nullable();
            $table->unsignedBigInteger('moq')->nullable();
            $table->json('price_breaks')->nullable();
            $table->string('availability_text', 255)->nullable();
            $table->timestamp('checked_at');
            $table->primary(['part_id', 'provider']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('distributor_inventory');
    }
};
