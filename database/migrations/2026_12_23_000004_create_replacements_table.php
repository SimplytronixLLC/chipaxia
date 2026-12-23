<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('replacements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('original_part_id')->constrained('parts')->cascadeOnDelete();
            $table->foreignId('replacement_part_id')->constrained('parts')->cascadeOnDelete();
            $table->string('compatibility')->default('form_fit_function');
            $table->string('confidence')->default('verified');
            $table->string('summary');
            $table->text('technical_notes')->nullable();
            $table->string('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamps();

            $table->unique(['original_part_id', 'replacement_part_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('replacements');
    }
};
