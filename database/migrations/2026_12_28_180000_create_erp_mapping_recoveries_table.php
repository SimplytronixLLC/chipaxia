<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_mapping_recoveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sourcing_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('mapping_id')->constrained('erp_rfq_links')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('before_mapping');
            $table->text('after_mapping');
            $table->text('reason');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_mapping_recoveries');
    }
};
