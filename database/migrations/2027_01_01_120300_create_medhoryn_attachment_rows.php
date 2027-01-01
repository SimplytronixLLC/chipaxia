<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medhoryn_attachment_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('attachment_id')->constrained('medhoryn_attachment_inventory')->cascadeOnDelete();
            $table->unsignedInteger('row_number');
            $table->string('part_number', 120);
            $table->string('manufacturer', 120)->nullable();
            $table->unsignedBigInteger('quantity')->nullable();
            $table->string('status', 32)->default('review_required');
            $table->timestamps();
            $table->unique(['attachment_id', 'row_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medhoryn_attachment_rows');
    }
};
