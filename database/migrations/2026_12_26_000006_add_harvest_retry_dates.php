<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void {
        Schema::table('part_candidates', function (Blueprint $table) {
            $table->timestamp('ca_retry_at')->nullable();
            $table->timestamp('publish_retry_at')->nullable();
            $table->index(['status','source','ca_retry_at']);
            $table->index(['status','source','publish_retry_at']);
        });
    }
    public function down(): void {
        Schema::table('part_candidates', function (Blueprint $table) {
            $table->dropIndex(['status','source','ca_retry_at']);
            $table->dropIndex(['status','source','publish_retry_at']);
            $table->dropColumn(['ca_retry_at','publish_retry_at']);
        });
    }
};
