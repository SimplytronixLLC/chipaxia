<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medhoryn_deferred_messages', function (Blueprint $table) {
            $table->id();
            $table->string('mailbox', 32);
            $table->string('folder', 191);
            $table->unsignedBigInteger('uid_validity');
            $table->unsignedBigInteger('uid');
            $table->unsignedBigInteger('bytes');
            $table->string('status', 32)->default('oversized_review');
            $table->timestamps();
            $table->unique(['mailbox', 'folder', 'uid_validity', 'uid'], 'medhoryn_deferred_uid_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medhoryn_deferred_messages');
    }
};
