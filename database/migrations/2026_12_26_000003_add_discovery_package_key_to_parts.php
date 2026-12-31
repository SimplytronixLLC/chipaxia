<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->string('discovery_package_key', 64)->nullable();
            $table->index(['category', 'discovery_package_key'], 'parts_discovery_package_idx');
        });
    }

    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropIndex('parts_discovery_package_idx');
            $table->dropColumn('discovery_package_key');
        });
    }
};
