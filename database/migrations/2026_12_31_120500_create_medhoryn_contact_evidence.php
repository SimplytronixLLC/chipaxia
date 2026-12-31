<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medhoryn_contact_evidence', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('medhoryn_contacts')->cascadeOnDelete();
            $table->string('kind', 40);
            $table->char('source_fingerprint', 64)->unique();
            $table->timestamp('occurred_at');
            $table->timestamps();
            $table->index(['contact_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medhoryn_contact_evidence');
    }
};
