<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('medhoryn_core_decisions', function (Blueprint $table) {
            $table->unsignedBigInteger('contact_id')->primary();
            $table->longText('decision');
            $table->longText('recovery');
            $table->timestamp('updated_at');
        });
    }
    public function down(): void { Schema::dropIfExists('medhoryn_core_decisions'); }
};
