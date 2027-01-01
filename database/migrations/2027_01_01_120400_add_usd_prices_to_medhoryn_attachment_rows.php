<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medhoryn_attachment_rows', function (Blueprint $table) {
            $table->decimal('target_price_usd', 18, 6)->nullable();
            $table->decimal('quoted_price_usd', 18, 6)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('medhoryn_attachment_rows', function (Blueprint $table) {
            $table->dropColumn(['target_price_usd', 'quoted_price_usd']);
        });
    }
};
