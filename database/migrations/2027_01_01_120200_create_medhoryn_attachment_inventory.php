<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medhoryn_attachment_inventory', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('medhoryn_contacts')->restrictOnDelete();
            $table->char('fingerprint', 64)->unique();
            $table->string('filename', 255);
            $table->unsignedInteger('bytes');
            $table->string('status', 32);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medhoryn_attachment_inventory');
    }
};
