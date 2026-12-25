<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('harvest_searches', function (Blueprint $table) {
            $table->id();
            $table->string('keyword', 100);
            $table->string('manufacturer', 100)->nullable();
            $table->string('category', 100)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('next_page')->default(1);
            $table->unsignedInteger('queued_total')->default(0);
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();
        });

        Schema::create('harvest_logs', function (Blueprint $table) {
            $table->id();
            $table->string('trigger', 10);
            $table->string('label');
            $table->unsignedInteger('page');
            $table->unsignedInteger('found')->default(0);
            $table->unsignedInteger('queued')->default(0);
            $table->json('part_numbers')->nullable();
            $table->string('error')->nullable();
            $table->timestamp('created_at')->index();
        });

        // Starting list. Admins edit it on the Data Collection page.
        $defaults = [
            'Texas Instruments' => ['TPS', 'LM', 'TLV', 'SN74', 'MSP430', 'OPA', 'ISO'],
            'Microchip Technology' => ['PIC16', 'PIC18', 'PIC32', 'ATMEGA', 'ATSAM', 'MCP'],
            'Infineon Technologies' => ['IRF', 'BSC', 'IPB', 'TLE', 'XMC', 'CY8C'],
            'Micron' => ['MT25', 'MT29', 'MT40', 'MT41', 'MT53'],
        ];

        foreach ($defaults as $manufacturer => $keywords) {
            foreach ($keywords as $keyword) {
                DB::table('harvest_searches')->insert([
                    'keyword' => $keyword,
                    'manufacturer' => $manufacturer,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('harvest_logs');
        Schema::dropIfExists('harvest_searches');
    }
};
