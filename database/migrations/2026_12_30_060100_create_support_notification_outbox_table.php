<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create(
            'support_notification_outbox',
            function (Blueprint $table) {
                $table->id();

                $table->foreignId('support_ticket_event_id')
                    ->constrained('support_ticket_events')
                    ->cascadeOnDelete();

                $table->string('status', 20)
                    ->default('pending');

                $table->unsignedInteger('attempts')
                    ->default(0);

                $table->timestamp('available_at')
                    ->nullable();

                $table->timestamp('claimed_at')
                    ->nullable();

                $table->timestamp('completed_at')
                    ->nullable();

                $table->string('error_code', 100)
                    ->nullable();

                $table->timestamps();

                $table->unique(
                    'support_ticket_event_id',
                    'support_outbox_event_unique'
                );

                $table->index(
                    ['status', 'available_at'],
                    'support_outbox_pending_index'
                );

                $table->index(
                    ['status', 'claimed_at'],
                    'support_outbox_claimed_index'
                );
            }
        );
    }

    public function down(): void
    {
        Schema::dropIfExists(
            'support_notification_outbox'
        );
    }
};
