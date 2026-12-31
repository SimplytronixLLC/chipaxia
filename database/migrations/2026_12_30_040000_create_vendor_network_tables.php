<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vendor_invitations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->restrictOnDelete();
            $t->foreignId('sourcing_request_id')->constrained()->restrictOnDelete();
            $t->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $t->string('status', 24)->default('open');
            $t->timestamps();
            $t->unique(['user_id', 'sourcing_request_id']);
        });
        Schema::create('vendor_responses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('vendor_invitation_id')->constrained()->restrictOnDelete();
            $t->uuid('external_key')->unique();
            $t->unsignedInteger('available_quantity');
            $t->decimal('cost', 14, 4);
            $t->string('date_code', 80);
            $t->string('lead_time', 100);
            $t->string('part_condition', 80);
            $t->string('packaging', 100)->nullable();
            $t->string('status', 24)->default('submitted');
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_responses');
        Schema::dropIfExists('vendor_invitations');
    }
};
