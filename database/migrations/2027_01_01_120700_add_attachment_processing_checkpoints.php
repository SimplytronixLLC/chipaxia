<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('medhoryn_attachment_inventory', function (Blueprint $table) {
            $table->string('storage_path')->nullable();
            $table->unsignedInteger('next_row')->default(2);
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('retry_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('medhoryn_attachment_inventory', function (Blueprint $table) {
            $table->dropColumn(['storage_path', 'next_row', 'attempts', 'retry_at']);
        });
    }
};
