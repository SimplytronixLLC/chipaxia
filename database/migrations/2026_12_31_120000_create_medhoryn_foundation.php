<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medhoryn_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained();
            $table->string('status', 32)->default('pending');
            $table->unsignedInteger('processed')->default(0);
            $table->unsignedInteger('accepted')->default(0);
            $table->unsignedInteger('rejected')->default(0);
            $table->timestamps();
        });
        Schema::create('medhoryn_contacts', function (Blueprint $table) {
            $table->id();
            $table->string('email', 254)->unique();
            $table->string('domain', 253)->index();
            $table->string('name')->nullable();
            $table->string('company')->nullable();
            $table->string('status', 32)->default('unverified')->index();
            $table->boolean('outreach_eligible')->default(false);
            $table->timestamp('suppressed_at')->nullable();
            $table->foreignId('medhoryn_import_id')->nullable()->constrained('medhoryn_imports')->nullOnDelete();
            $table->timestamps();
        });
        Schema::create('medhoryn_audit_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('event', 80)->index();
            $table->json('metadata')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medhoryn_audit_events');
        Schema::dropIfExists('medhoryn_contacts');
        Schema::dropIfExists('medhoryn_imports');
    }
};
