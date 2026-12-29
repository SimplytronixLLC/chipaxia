<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->text('datasheet_url')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('parts')->whereRaw((DB::getDriverName() === 'sqlite' ? 'LENGTH' : 'CHAR_LENGTH').'(datasheet_url) > 255')->exists()) {
            throw new \RuntimeException('Cannot shrink datasheet_url without losing data.');
        }
        Schema::table('parts', function (Blueprint $table) {
            $table->string('datasheet_url', 255)->nullable()->change();
        });
    }
};
