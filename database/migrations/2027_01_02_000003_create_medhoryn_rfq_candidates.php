<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('medhoryn_rfq_candidates', function(Blueprint $table) {
   $table->id();
   $table->foreignId('contact_id')->constrained('medhoryn_contacts')->cascadeOnDelete();
   $table->string('source_fingerprint',64)->unique();
   $table->string('part_number',80);
   $table->unsignedBigInteger('quantity');
   $table->string('status',32)->default('pending_review')->index();
   $table->timestamps();
  });
 }
 public function down(): void { Schema::dropIfExists('medhoryn_rfq_candidates'); }
};
