<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('catalog_expansion_requests', function (Blueprint $table) {
            $table->id();
            $table->string('mpn', 120);
            $table->string('outcome', 32)->default('pending');
            $table->timestamps();
            $table->index(['created_at', 'outcome']);
            $table->index('mpn');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('catalog_expansion_requests');
    }
};
