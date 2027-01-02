<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('medhoryn_intelligence_profiles', function (Blueprint $t) {
   $t->foreignId('contact_id')->primary()->constrained('medhoryn_contacts')->cascadeOnDelete();
   $t->unsignedInteger('history_score'); $t->string('segment',32); $t->json('profile'); $t->timestamps();
  });
  Schema::create('medhoryn_outreach_drafts', function (Blueprint $t) {
   $t->id(); $t->foreignId('contact_id')->unique()->constrained('medhoryn_contacts')->cascadeOnDelete();
   $t->string('subject'); $t->text('body'); $t->string('status',32)->default('pending_review'); $t->timestamps();
  });
 }
 public function down(): void { Schema::dropIfExists('medhoryn_outreach_drafts'); Schema::dropIfExists('medhoryn_intelligence_profiles'); }
};
