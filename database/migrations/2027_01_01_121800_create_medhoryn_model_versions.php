<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('medhoryn_model_versions', function (Blueprint $table) {
            $table->id();
            $table->char('fingerprint', 64)->unique();
            $table->string('algorithm', 40);
            $table->string('status', 24)->default('shadow')->index();
            $table->longText('encrypted_model');
            $table->json('metrics');
            $table->unsignedInteger('training_count');
            $table->unsignedInteger('evaluation_count');
            $table->timestamps();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('medhoryn_model_versions');
    }
};
