<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('medhoryn_deferred_messages', function (Blueprint $table) {
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('retry_at')->nullable();
        });
    }
    public function down(): void {
        Schema::table('medhoryn_deferred_messages', function (Blueprint $table) {
            $table->dropColumn(['attempts', 'retry_at']);
        });
    }
};
