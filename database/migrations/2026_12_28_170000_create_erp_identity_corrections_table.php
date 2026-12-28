<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('erp_identity_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sourcing_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('before_identity');
            $table->text('after_identity');
            $table->text('reason');
            $table->timestamp('created_at');
            $table->index(['sourcing_request_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_identity_corrections');
    }
};
