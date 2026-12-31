<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'support_notification_deliveries',
            function (Blueprint $table) {
                $table->id();

                $table->foreignId('support_ticket_event_id')
                    ->constrained('support_ticket_events')
                    ->cascadeOnDelete();

                $table->foreignId('user_id')
                    ->constrained('users')
                    ->cascadeOnDelete();

                $table->string('channel', 20)
                    ->default('email');

                $table->string('status', 20)
                    ->default('pending');

                $table->unsignedInteger('attempts')
                    ->default(0);

                $table->timestamp('attempted_at')
                    ->nullable();

                $table->timestamp('sent_at')
                    ->nullable();

                $table->string('error_code', 100)
                    ->nullable();

                $table->timestamps();

                $table->unique(
                    [
                        'support_ticket_event_id',
                        'user_id',
                        'channel',
                    ],
                    'support_delivery_unique'
                );

                $table->index(
                    ['status', 'created_at'],
                    'support_delivery_status_index'
                );

                $table->index(
                    ['user_id', 'status'],
                    'support_delivery_user_index'
                );
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'support_notification_deliveries'
        );
    }
};
