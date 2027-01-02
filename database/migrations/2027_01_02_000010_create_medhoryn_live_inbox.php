<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void {
  Schema::create('medhoryn_live_checkpoints', function(Blueprint $t){$t->string('mailbox')->primary();$t->unsignedBigInteger('uid_validity');$t->unsignedBigInteger('last_uid')->default(0);$t->timestamps();});
  Schema::create('medhoryn_live_messages', function(Blueprint $t){$t->id();$t->string('mailbox',100);$t->unsignedBigInteger('uid_validity');$t->unsignedBigInteger('uid');$t->longText('encrypted_message')->nullable();$t->string('status',40)->default('pending_review');$t->timestamps();$t->unique(['mailbox','uid_validity','uid']);});
 }
 public function down(): void {Schema::dropIfExists('medhoryn_live_messages');Schema::dropIfExists('medhoryn_live_checkpoints');}
};
