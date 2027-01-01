<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medhoryn_mail_scan_plan', function (Blueprint $table) {
            $table->id();
            $table->string('mailbox', 32);
            $table->string('folder', 191);
            $table->string('direction', 20);
            $table->string('status', 32)->default('review_required')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('retry_at')->nullable();
            $table->timestamps();
            $table->unique(['mailbox', 'folder']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medhoryn_mail_scan_plan');
    }
};
