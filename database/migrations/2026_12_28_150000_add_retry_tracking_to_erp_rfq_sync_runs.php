<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('erp_rfq_sync_runs', function (Blueprint $table) {
            $table->unsignedBigInteger('retry_of_id')->nullable()->unique();
            $table->unsignedBigInteger('requested_by')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('erp_rfq_sync_runs', function (Blueprint $table) {
            $table->dropUnique(['retry_of_id']);
            $table->dropColumn(['retry_of_id', 'requested_by']);
        });
    }
};
