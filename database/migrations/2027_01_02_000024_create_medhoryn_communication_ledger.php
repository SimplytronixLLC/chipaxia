<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void {
        Schema::create('medhoryn_communication_ledger', function (Blueprint $t) {
            $t->id();
            $t->foreignId('contact_id')->constrained('medhoryn_contacts')->restrictOnDelete();
            $t->char('source_fingerprint',64)->unique();
            $t->string('kind',32);
            $t->timestamp('occurred_at');
            $t->timestamps();
            $t->index(['contact_id','occurred_at']);
        });
    }
    public function down(): void { Schema::dropIfExists('medhoryn_communication_ledger'); }
};
