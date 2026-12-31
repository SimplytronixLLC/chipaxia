<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_submissions', function (Blueprint $table) {
            $table->decimal('unit_price', 10, 4)->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('stock_submissions')->whereNull('unit_price')->exists()) {
            throw new RuntimeException('Resolve unpriced submissions before rollback.');
        }
        Schema::table('stock_submissions', function (Blueprint $table) {
            $table->decimal('unit_price', 10, 4)->nullable(false)->change();
        });
    }
};
