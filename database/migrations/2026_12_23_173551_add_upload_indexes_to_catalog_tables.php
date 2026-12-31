<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            if (! Schema::hasIndex('parts', 'parts_mfr_mpn_idx')) {
                $table->index(['manufacturer', 'part_number'], 'parts_mfr_mpn_idx');
            }
            if (! Schema::hasIndex('parts', 'parts_lifecycle_idx')) {
                $table->index('lifecycle_status', 'parts_lifecycle_idx');
            }
        });

        Schema::table('stock_offers', function (Blueprint $table) {
            if (! Schema::hasIndex('stock_offers', 'stock_offers_part_idx')) {
                $table->index('part_id', 'stock_offers_part_idx');
            }
            if (! Schema::hasIndex('stock_offers', 'stock_offers_lot_idx')) {
                $table->index('lot_code', 'stock_offers_lot_idx');
            }
        });

        Schema::table('replacements', function (Blueprint $table) {
            if (! Schema::hasIndex('replacements', 'replacements_orig_idx')) {
                $table->index('original_part_id', 'replacements_orig_idx');
            }
            if (! Schema::hasIndex('replacements', 'replacements_repl_idx')) {
                $table->index('replacement_part_id', 'replacements_repl_idx');
            }
            if (! Schema::hasIndex('replacements', 'replacements_pair_unique')) {
                $table->unique(['original_part_id', 'replacement_part_id'], 'replacements_pair_unique');
            }
        });
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS parts_mfr_mpn_idx');
        DB::statement('DROP INDEX IF EXISTS parts_lifecycle_idx');
        DB::statement('DROP INDEX IF EXISTS stock_offers_part_idx');
        DB::statement('DROP INDEX IF EXISTS stock_offers_lot_idx');
        DB::statement('DROP INDEX IF EXISTS replacements_orig_idx');
        DB::statement('DROP INDEX IF EXISTS replacements_repl_idx');
        DB::statement('DROP INDEX IF EXISTS replacements_pair_unique');
    }
};
