<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('part_candidates', function (Blueprint $table) {
            $table->id();
            $table->string('source', 30)->index();
            $table->string('manufacturer');
            $table->string('part_number');
            $table->string('category')->nullable();
            $table->string('description')->nullable();
            $table->longText('raw_data');
            $table->string('status', 20)->default('pending')->index();
            $table->timestamps();

            // A rejected part stays on record, so it is not queued again.
            $table->unique(['manufacturer', 'part_number']);
        });

        Schema::table('parts', function (Blueprint $table) {
            // Lets everything from one supplier be found or removed later.
            $table->string('data_source', 30)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropIndex(['data_source']);
            $table->dropColumn('data_source');
        });

        Schema::dropIfExists('part_candidates');
    }
};
