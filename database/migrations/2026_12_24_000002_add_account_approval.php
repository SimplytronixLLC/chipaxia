<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('account_status')->default('pending')->index();
            $table->string('supplier_code')->nullable()->unique();
        });

        // People who registered before approvals existed keep full access.
        DB::table('users')->update(['account_status' => 'approved']);

        Schema::create('stock_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('part_number');
            $table->string('manufacturer');
            $table->unsignedInteger('quantity');
            $table->decimal('unit_price', 10, 4);
            $table->string('date_code')->nullable();
            $table->string('status')->default('pending')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_submissions');

        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['supplier_code']);
            $table->dropIndex(['account_status']);
            $table->dropColumn(['account_status', 'supplier_code']);
        });
    }
};
