<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('medhoryn_source_rows', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_id')->constrained('medhoryn_imports')->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('medhoryn_contacts')->nullOnDelete();
            $table->unsignedInteger('row_number');
            $table->longText('payload');
            $table->timestamp('created_at');
            $table->unique(['import_id', 'row_number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('medhoryn_source_rows');
    }
};
