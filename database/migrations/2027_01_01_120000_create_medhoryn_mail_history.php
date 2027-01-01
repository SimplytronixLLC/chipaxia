<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medhoryn_mail_history', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('medhoryn_contacts')->restrictOnDelete();
            $table->char('fingerprint', 64)->unique();
            $table->string('direction', 12);
            $table->string('classification', 32)->index();
            $table->timestamp('occurred_at')->nullable();
            $table->timestamps();
            $table->index(['contact_id', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medhoryn_mail_history');
    }
};
