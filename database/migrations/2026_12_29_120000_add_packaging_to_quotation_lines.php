<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['supplier_offer_records', 'sales_quotation_lines'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->string('packaging', 100)->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['sales_quotation_lines', 'supplier_offer_records'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('packaging');
            });
        }
    }
};
