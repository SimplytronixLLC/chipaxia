<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medhoryn_attachment_rows', function (Blueprint $table) {
            $table->date('requirement_date')->nullable();
            $table->string('source_reference', 191)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('medhoryn_attachment_rows', function (Blueprint $table) {
            $table->dropColumn(['requirement_date', 'source_reference']);
        });
    }
};
