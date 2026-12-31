<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_notification_preferences', function (Blueprint $t) {
            $t->foreignId('user_id')->primary()->constrained('users')->cascadeOnDelete();
            $t->boolean('desktop')->default(false);
            $t->boolean('sound')->default(false);
            $t->boolean('email')->default(false);
            $t->boolean('digest')->default(false);
            $t->boolean('auto_refresh')->default(true);
            $t->timestamps();
        });
        Schema::create('admin_notification_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('category', 40);
            $t->unsignedInteger('count');
            $t->timestamp('read_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'category', 'id']);
        });
        Schema::create('admin_notification_deliveries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $t->string('slot', 80);
            $t->string('status', 20);
            $t->timestamps();
            $t->unique(['user_id', 'slot']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_notification_deliveries');
        Schema::dropIfExists('admin_notification_events');
        Schema::dropIfExists('admin_notification_preferences');
    }
};
