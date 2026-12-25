<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('harvest_searches', function (Blueprint $table) {
            $table->boolean('last_failed')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('harvest_searches', function (Blueprint $table) {
            $table->dropColumn('last_failed');
        });
    }
};
