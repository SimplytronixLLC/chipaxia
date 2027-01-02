<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('medhoryn_core_checkpoints', function (Blueprint $table) {
            $table->string('worker', 64)->primary();
            $table->unsignedBigInteger('cursor')->default(0);
            $table->unsignedBigInteger('completed_scans')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medhoryn_core_checkpoints');
    }
};
