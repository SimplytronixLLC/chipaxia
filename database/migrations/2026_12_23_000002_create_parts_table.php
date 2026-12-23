<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('parts', function (Blueprint $table) {
            $table->id();
            $table->string('part_number')->index();
            $table->string('manufacturer')->index();
            $table->string('category')->index();
            $table->string('description');
            $table->string('package_type')->nullable();
            $table->string('lifecycle_status')->default('active')->index();
            $table->date('eol_date')->nullable();
            $table->boolean('rohs_compliant')->default(true);
            $table->unsignedInteger('lead_time_weeks')->nullable();
            $table->decimal('typical_price', 10, 4)->nullable();
            $table->string('datasheet_url')->nullable();
            $table->text('sourcing_note')->nullable();
            $table->boolean('featured')->default(false);
            $table->timestamps();

            $table->unique(['manufacturer', 'part_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('parts');
    }
};
