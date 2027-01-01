<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('medhoryn_reply_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('medhoryn_contacts')->restrictOnDelete();
            $table->char('source_fingerprint', 64)->unique();
            $table->string('intent', 32);
            $table->string('status', 32)->default('pending')->index();
            $table->timestamp('occurred_at');
            $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('medhoryn_reply_reviews');
    }
};
