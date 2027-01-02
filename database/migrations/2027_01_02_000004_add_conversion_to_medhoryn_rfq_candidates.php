<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
 public function up(): void { Schema::table('medhoryn_rfq_candidates', function(Blueprint $t){$t->foreignId('sourcing_request_id')->nullable()->unique()->constrained('sourcing_requests')->restrictOnDelete();}); }
 public function down(): void { Schema::table('medhoryn_rfq_candidates', function(Blueprint $t){$t->dropForeign(['sourcing_request_id']);$t->dropUnique(['sourcing_request_id']);$t->dropColumn('sourcing_request_id');}); }
};
