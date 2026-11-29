<?php

namespace App\Models;

use Illuminate\Notifications\DatabaseNotification;

class InAppNotification extends DatabaseNotification
{
    protected $table = 'notifications';

    protected $fillable = [
        'id',
        'type',
        'notifiable_type',
        'notifiable_id',
        'data',
        'idempotency_key',
        'read_at',
    ];
}
