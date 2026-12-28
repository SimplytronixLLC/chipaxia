<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            DB::table('stock_offers')->where('lot_code', 'like', 'DEMO-FILL-%')
                ->select('id', 'lot_code')->chunkById(500, function ($rows) {
                    foreach ($rows as $row) {
                        if (!str_starts_with($row->lot_code, 'DEMO-FILL-')) continue;
                        $code = 'ASSOCIATE-FILL-'.substr($row->lot_code, strlen('DEMO-FILL-'));
                        if (DB::table('stock_offers')->where('lot_code', $code)->where('id', '!=', $row->id)->exists()) {
                            throw new \RuntimeException('Associate lot code already exists: '.$code);
                        }
                        DB::table('stock_offers')->where('id', $row->id)->update(['lot_code' => $code]);
                    }
                });
            DB::table('stock_offers')->where('supplier_code', 'DEMO-SAMPLE')
                ->update(['supplier_code' => 'ASSOCIATE-SAMPLE']);
        });
    }

    public function down(): void
    {
        // Do not rename genuine associate records on rollback.
        throw new \RuntimeException('Identifier migration is irreversible; restore a database backup if required.');
    }
};
