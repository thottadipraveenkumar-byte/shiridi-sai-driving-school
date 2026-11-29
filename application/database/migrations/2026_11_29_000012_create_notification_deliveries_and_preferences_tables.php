<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->cascadeOnDelete();
            $table->boolean('email_enabled')->default(true);
            $table->boolean('whatsapp_enabled')->default(false);
            $table->boolean('whatsapp_opted_in')->default(false);
            $table->timestamp('whatsapp_opt_in_at')->nullable();
            $table->timestamp('whatsapp_opt_out_at')->nullable();
            $table->string('whatsapp_consent_source', 100)->nullable();
            $table->string('whatsapp_phone_e164', 20)->nullable();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('notification_deliveries', function (Blueprint $table) {
            $table->id();
            $table->uuid('in_app_notification_id')->nullable();
            $table->foreignId('recipient_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('recipient_address', 191)->nullable();
            $table->string('notification_type', 100);
            $table->string('channel', 20);
            $table->string('provider', 40);
            $table->string('status', 30)->default('pending');
            $table->string('idempotency_key', 191)->unique();
            $table->unsignedTinyInteger('attempt_count')->default(0);
            $table->unsignedTinyInteger('max_attempts')->default(3);
            $table->timestamp('last_attempted_at')->nullable();
            $table->timestamp('next_retry_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('provider_message_id', 191)->nullable();
            $table->string('failure_category', 60)->nullable();
            $table->string('failure_message', 500)->nullable();
            $table->json('payload_summary')->nullable();
            $table->timestamps();

            $table->foreign('in_app_notification_id')
                ->references('id')
                ->on('notifications')
                ->nullOnDelete();

            $table->index(['recipient_user_id', 'channel', 'status'], 'notif_deliv_recipient_chan_status_idx');
            $table->index(['status', 'next_retry_at'], 'notif_deliv_status_retry_idx');
            $table->index('provider_message_id', 'notif_deliv_provider_msg_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
        Schema::dropIfExists('notification_preferences');
    }
};
