<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medhoryn_imports', function (Blueprint $table) {
            $table->string('storage_path')->nullable();
            $table->char('source_hash', 64)->nullable();
            $table->json('mapping')->nullable();
            $table->unsignedInteger('next_row')->default(2);
            $table->unsignedInteger('total_rows')->default(0);
            $table->unsignedInteger('requirements_added')->default(0);
            $table->unsignedInteger('requirements_unmatched')->default(0);
            $table->unsignedInteger('requirements_invalid')->default(0);
            $table->unsignedInteger('requirements_duplicates')->default(0);
            $table->string('failure_code')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('medhoryn_imports', function (Blueprint $table) {
            $table->dropColumn(['storage_path', 'source_hash', 'mapping', 'next_row', 'total_rows', 'requirements_added', 'requirements_unmatched', 'requirements_invalid', 'requirements_duplicates', 'failure_code']);
        });
    }
};
