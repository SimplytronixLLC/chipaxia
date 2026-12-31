<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medhoryn_domain_checks', function (Blueprint $table) {
            $table->string('domain', 253)->primary();
            $table->string('outcome', 32);
            $table->timestamp('checked_at');
            $table->timestamp('retry_at')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medhoryn_domain_checks');
    }
};
