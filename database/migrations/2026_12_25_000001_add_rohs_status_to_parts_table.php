<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Null means unknown. The older rohs_compliant column defaults to true,
        // which claimed compliance for parts nobody had checked.
        Schema::table('parts', function (Blueprint $table) {
            $table->string('rohs_status', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropColumn('rohs_status');
        });
    }
};
