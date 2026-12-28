<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('sales_quotations', function (Blueprint $table) {
            $table->timestamp('tax_confirmed_at')->nullable();
            $table->foreignId('tax_confirmed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('external_key')->nullable()->unique();
            $table->unsignedBigInteger('erp_proposal_id')->nullable()->unique();
            $table->string('erp_reference', 150)->nullable();
            $table->string('erp_sync_status', 32)->default('pending')->index();
            $table->text('erp_sync_error')->nullable();
            $table->timestamp('erp_synced_at')->nullable();
        });
        Schema::table('sales_quotation_lines', function (Blueprint $table) {
            $table->unsignedSmallInteger('tax_rate_basis_points')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales_quotation_lines', function (Blueprint $table) {
            $table->dropColumn('tax_rate_basis_points');
        });
        Schema::table('sales_quotations', function (Blueprint $table) {
            $table->dropForeign(['tax_confirmed_by']);
            $table->dropUnique(['external_key']);
            $table->dropUnique(['erp_proposal_id']);
            $table->dropIndex(['erp_sync_status']);
        });
        Schema::table('sales_quotations', function (Blueprint $table) {
            $table->dropColumn(['tax_confirmed_at', 'tax_confirmed_by', 'external_key',
                'erp_proposal_id', 'erp_reference', 'erp_sync_status', 'erp_sync_error', 'erp_synced_at']);
        });
    }
};
