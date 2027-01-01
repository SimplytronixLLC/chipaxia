<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('medhoryn_attachment_inventory', function (Blueprint $table) {
            $table->char('content_sha256', 64)->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('medhoryn_attachment_inventory', function (Blueprint $table) {
            $table->dropColumn('content_sha256');
        });
    }
};
