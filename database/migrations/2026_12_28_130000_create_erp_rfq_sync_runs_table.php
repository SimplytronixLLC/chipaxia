<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_rfq_sync_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sourcing_request_id')->constrained('sourcing_requests')->restrictOnDelete();
            $table->string('status', 32)->default('queued')->index();
            $table->string('reason_code', 80)->nullable();
            $table->unsignedBigInteger('candidate_company_id')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
            $table->index(['sourcing_request_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_rfq_sync_runs');
    }
};
