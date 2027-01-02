<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table('medhoryn_outreach_drafts', function (Blueprint $table) { $table->timestamp('review_due_at')->nullable(); }); }
    public function down(): void { Schema::table('medhoryn_outreach_drafts', function (Blueprint $table) { $table->dropColumn('review_due_at'); }); }
};
