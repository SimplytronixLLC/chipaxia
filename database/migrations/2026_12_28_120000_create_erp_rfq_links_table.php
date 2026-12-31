<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('erp_rfq_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sourcing_request_id')->unique()->constrained('sourcing_requests')->restrictOnDelete();
            $table->unsignedBigInteger('erp_thirdparty_id')->nullable()->index();
            $table->unsignedBigInteger('erp_contact_id')->nullable()->index();
            $table->string('status', 32)->default('pending')->index();
            $table->unsignedInteger('attempts')->default(0);
            $table->string('last_error_code', 80)->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('erp_rfq_links');
    }
};
