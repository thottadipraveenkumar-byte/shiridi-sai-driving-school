<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationDelivery extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_SENT = 'sent';
    public const STATUS_DELIVERED = 'delivered';
    public const STATUS_FAILED = 'failed';
    public const STATUS_RETRY_SCHEDULED = 'retry_scheduled';
    public const STATUS_SKIPPED = 'skipped';
    public const STATUS_CANCELLED = 'cancelled';

    protected $fillable = [
        'in_app_notification_id',
        'recipient_user_id',
        'recipient_address',
        'notification_type',
        'channel',
        'provider',
        'status',
        'idempotency_key',
        'attempt_count',
        'max_attempts',
        'last_attempted_at',
        'next_retry_at',
        'sent_at',
        'delivered_at',
        'provider_message_id',
        'failure_category',
        'failure_message',
        'payload_summary',
    ];

    protected function casts(): array
    {
        return [
            'attempt_count' => 'integer',
            'max_attempts' => 'integer',
            'last_attempted_at' => 'datetime',
            'next_retry_at' => 'datetime',
            'sent_at' => 'datetime',
            'delivered_at' => 'datetime',
            'payload_summary' => 'array',
        ];
    }

    public function notification(): BelongsTo
    {
        return $this->belongsTo(InAppNotification::class, 'in_app_notification_id');
    }

    public function recipient(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recipient_user_id');
    }
}
