<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('medhoryn_inbound_receipts', function(Blueprint $table) {
   $table->id(); $table->string('fingerprint',64)->unique();
   $table->unsignedBigInteger('contact_id')->nullable();
   $table->string('status',40); $table->string('intent',80)->nullable();
   $table->timestamps();
  });
 }
 public function down(): void { Schema::dropIfExists('medhoryn_inbound_receipts'); }
};
