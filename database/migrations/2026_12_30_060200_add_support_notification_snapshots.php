<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table(
            'support_notification_deliveries',
            function (Blueprint $table) {
                $table->json('payload')->nullable();

                $table->timestamp('cancelled_at')
                    ->nullable();

                $table->timestamp('uncertain_at')
                    ->nullable();

                $table->index(
                    ['status', 'attempted_at'],
                    'support_delivery_attempt_index'
                );
            }
        );
    }

    public function down(): void
    {
        Schema::table(
            'support_notification_deliveries',
            function (Blueprint $table) {
                $table->dropIndex(
                    'support_delivery_attempt_index'
                );

                $table->dropColumn([
                    'payload',
                    'cancelled_at',
                    'uncertain_at',
                ]);
            }
        );
    }
};
