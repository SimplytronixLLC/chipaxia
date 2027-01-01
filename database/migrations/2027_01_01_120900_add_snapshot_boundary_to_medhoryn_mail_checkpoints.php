<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::table('medhoryn_mail_checkpoints', function (Blueprint $table) {
            $table->unsignedBigInteger('snapshot_uid')->nullable();
        });
    }
    public function down(): void {
        Schema::table('medhoryn_mail_checkpoints', function (Blueprint $table) {
            $table->dropColumn('snapshot_uid');
        });
    }
};
