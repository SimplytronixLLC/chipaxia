<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('medhoryn_decision_history', function (Blueprint $t) {
   $t->id(); $t->foreignId('contact_id')->constrained('medhoryn_contacts')->cascadeOnDelete();
   $t->longText('decision'); $t->timestamp('created_at');
  });
 }
 public function down(): void { Schema::dropIfExists('medhoryn_decision_history'); }
};
