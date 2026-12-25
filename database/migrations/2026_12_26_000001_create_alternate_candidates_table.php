<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alternate_candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('original_part_id')->constrained('parts')->cascadeOnDelete();
            $table->foreignId('candidate_part_id')->constrained('parts')->cascadeOnDelete();
            $table->decimal('score', 5, 2)->default(0);
            $table->string('compatibility', 40)->default('engineering_review');
            $table->string('status', 30)->default('candidate')->index();
            $table->json('matched_specs')->nullable();
            $table->json('different_specs')->nullable();
            $table->json('unknown_specs')->nullable();
            $table->string('discovery_method', 40)->default('catalog_similarity');
            $table->timestamp('discovered_at')->nullable();
            $table->string('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();

            $table->unique(['original_part_id', 'candidate_part_id']);
            $table->index(['original_part_id', 'score']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alternate_candidates');
    }
};
