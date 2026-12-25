<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('ic_discovery_progress', function (Blueprint $table) {
            $table->foreignId('part_id')->constrained('parts')->cascadeOnDelete();
            $table->string('rules_version', 32);
            $table->string('outcome', 32);
            $table->timestamp('retry_at');
            $table->timestamp('source_updated_at')->nullable();
            $table->primary(['part_id', 'rules_version']);
            $table->index(['rules_version', 'retry_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ic_discovery_progress');
    }
};
