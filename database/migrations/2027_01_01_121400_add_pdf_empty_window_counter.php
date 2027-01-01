<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medhoryn_attachment_inventory', function (Blueprint $table) {
            $table->unsignedInteger('pdf_empty_windows')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('medhoryn_attachment_inventory', function (Blueprint $table) {
            $table->dropColumn('pdf_empty_windows');
        });
    }
};
