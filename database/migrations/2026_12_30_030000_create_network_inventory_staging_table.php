<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('network_inventory_staging', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('part_id')->nullable()->index();
            $table->text('part_number');
            $table->text('manufacturer')->nullable();
            $table->unsignedBigInteger('quantity');
            $table->text('supplier_code')->nullable();
            $table->string('inventory_status', 32)->default('pending_confirmation')->index();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('network_inventory_staging');
    }
};
