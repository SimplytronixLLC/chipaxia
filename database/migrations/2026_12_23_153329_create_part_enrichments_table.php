<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('part_enrichments', function (Blueprint $table) {
            $table->id();

            // Primary lookup keys (matches your future 500k parts table without forcing a FK yet)
            $table->string('mpn', 120)->index();
            $table->string('manufacturer', 120)->nullable()->index();
            $table->string('slug', 180)->unique();

            // Enrichment lifecycle
            $table->enum('status', ['pending', 'processing', 'enriched', 'failed'])
                ->default('pending')
                ->index();
            $table->string('source_type', 40)->nullable(); // e.g. 'pdf_datasheet', 'oem_excess', 'manual'
            $table->string('datasheet_url', 500)->nullable();

            // Differentiated engineering & brokerage data (avoids duplicate API content)
            $table->string('lifecycle_status', 40)->nullable()->index(); // Active, NRND, EOL, Obsolete
            $table->text('pcn_eol_notes')->nullable();
            $table->text('engineering_summary')->nullable();
            $table->json('pin_to_pin_replacements')->nullable(); // [{mpn, manufacturer, delta_notes}]
            $table->json('key_specs')->nullable();               // extracted parametric specs

            // Demand & OEM excess signals
            $table->unsignedInteger('search_hits')->default(1);
            $table->boolean('has_oem_excess')->default(false)->index();

            // SEO Gate fields
            $table->boolean('is_indexable')->default(false)->index();
            $table->timestamp('enriched_at')->nullable();
            $table->timestamp('last_requested_at')->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('part_enrichments');
    }
};
