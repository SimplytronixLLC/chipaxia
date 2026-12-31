<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'tax_confirmed_at' => fn (Blueprint $t) => $t->timestamp('tax_confirmed_at')->nullable(),
            'tax_confirmed_by' => fn (Blueprint $t) => $t->foreignId('tax_confirmed_by')->nullable()->constrained('users')->nullOnDelete(),
            'external_key' => fn (Blueprint $t) => $t->uuid('external_key')->nullable(),
            'erp_sync_status' => fn (Blueprint $t) => $t->string('erp_sync_status', 32)->default('pending'),
            'erp_sync_error' => fn (Blueprint $t) => $t->text('erp_sync_error')->nullable(),
            'erp_synced_at' => fn (Blueprint $t) => $t->timestamp('erp_synced_at')->nullable(),
        ];
        foreach ($columns as $name => $add) {
            if (! Schema::hasColumn('sales_quotations', $name)) {
                Schema::table('sales_quotations', $add);
            }
        }
        if (! Schema::hasIndex('sales_quotations', ['external_key'], 'unique')) {
            Schema::table('sales_quotations', fn (Blueprint $t) => $t->unique('external_key'));
        }
        if (! Schema::hasIndex('sales_quotations', ['erp_sync_status'])) {
            Schema::table('sales_quotations', fn (Blueprint $t) => $t->index('erp_sync_status'));
        }
        if (! Schema::hasColumn('sales_quotation_lines', 'tax_rate_basis_points')) {
            Schema::table('sales_quotation_lines', fn (Blueprint $t) => $t->unsignedSmallInteger('tax_rate_basis_points')->nullable());
        }
    }

    public function down(): void
    {
        Schema::table('sales_quotation_lines', fn (Blueprint $t) => $t->dropColumn('tax_rate_basis_points'));
        Schema::table('sales_quotations', function (Blueprint $t) {
            $t->dropForeign(['tax_confirmed_by']);
            $t->dropUnique(['external_key']);
            $t->dropIndex(['erp_sync_status']);
        });
        Schema::table('sales_quotations', fn (Blueprint $t) => $t->dropColumn([
            'tax_confirmed_at', 'tax_confirmed_by', 'external_key', 'erp_sync_status', 'erp_sync_error', 'erp_synced_at',
        ]));
    }
};
