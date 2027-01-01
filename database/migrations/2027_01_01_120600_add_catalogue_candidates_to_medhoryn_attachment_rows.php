<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medhoryn_attachment_rows', function (Blueprint $table) {
            $table->foreignId('candidate_part_id')->nullable()->constrained('parts')->nullOnDelete();
            $table->string('catalogue_match_status', 32)->default('pending');
        });
    }

    public function down(): void
    {
        Schema::table('medhoryn_attachment_rows', function (Blueprint $table) {
            $table->dropConstrainedForeignId('candidate_part_id');
            $table->dropColumn('catalogue_match_status');
        });
    }
};
