<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medhoryn_requirements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('medhoryn_contacts')->restrictOnDelete();
            $table->foreignId('import_id')->nullable()->constrained('medhoryn_imports')->nullOnDelete();
            $table->string('part_number')->index();
            $table->string('manufacturer')->nullable();
            $table->unsignedBigInteger('quantity')->nullable();
            $table->date('requirement_date')->nullable();
            $table->decimal('target_price_usd', 18, 6)->nullable();
            $table->decimal('quoted_price_usd', 18, 6)->nullable();
            $table->string('historical_status', 80)->nullable();
            $table->text('remarks')->nullable();
            $table->string('source_reference')->nullable();
            $table->char('source_fingerprint', 64)->unique();
            $table->timestamps();
            $table->index(['contact_id', 'requirement_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medhoryn_requirements');
    }
};
