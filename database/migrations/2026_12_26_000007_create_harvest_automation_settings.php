<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('harvest_automation_settings', function (Blueprint $table) {
            $table->id();
            $table->boolean('enabled')->default(false);
            $table->unsignedInteger('batch_size')->default(20);
            $table->unsignedInteger('ca_reserve')->default(100);
            $table->timestamps();
        });
    }
    public function down(): void { Schema::dropIfExists('harvest_automation_settings'); }
};
