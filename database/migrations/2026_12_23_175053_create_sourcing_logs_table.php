<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sourcing_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('part_id')->constrained('parts')->cascadeOnDelete();
            $table->foreignId('sourcing_request_id')->nullable()->constrained('sourcing_requests')->nullOnDelete();
            $table->string('vendor_name', 160);
            $table->string('channel', 32);
            $table->string('status', 32);
            $table->unsignedInteger('quoted_qty')->nullable();
            $table->decimal('unit_price', 12, 4)->nullable();
            $table->unsignedInteger('lead_time_days')->nullable();
            $table->text('notes')->nullable();
            $table->string('checked_by', 160)->nullable();
            $table->timestamps();

            $table->index(['part_id', 'created_at'], 'sourcing_logs_part_created_idx');
            $table->index('sourcing_request_id', 'sourcing_logs_rfq_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sourcing_logs');
    }
};
