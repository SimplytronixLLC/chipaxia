<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('background_worker_runs', function (Blueprint $table) {
            $table->id();
            $table->string('worker', 120)->index();
            $table->string('status', 24)->index();
            $table->unsignedBigInteger('processed')->default(0);
            $table->unsignedBigInteger('total')->nullable();
            $table->json('result')->nullable();
            $table->string('failure_code')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('heartbeat_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('background_worker_runs');
    }
};
