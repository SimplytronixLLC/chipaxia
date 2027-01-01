<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medhoryn_attachment_inventory', function (Blueprint $table) {
            $table->unsignedInteger('pdf_page_count')->nullable();
            $table->unsignedInteger('pdf_next_page')->default(1);
        });
    }

    public function down(): void
    {
        Schema::table('medhoryn_attachment_inventory', function (Blueprint $table) {
            $table->dropColumn(['pdf_page_count', 'pdf_next_page']);
        });
    }
};
