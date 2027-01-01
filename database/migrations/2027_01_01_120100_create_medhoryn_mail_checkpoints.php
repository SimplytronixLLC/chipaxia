<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medhoryn_mail_checkpoints', function (Blueprint $table) {
            $table->id();
            $table->string('mailbox', 32);
            $table->string('folder', 191);
            $table->unsignedBigInteger('uid_validity');
            $table->unsignedBigInteger('last_uid')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->unique(['mailbox', 'folder']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medhoryn_mail_checkpoints');
    }
};
