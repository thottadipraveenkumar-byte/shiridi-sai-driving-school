<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationPreference extends Model
{
    protected $fillable = [
        'user_id',
        'email_enabled',
        'whatsapp_enabled',
        'whatsapp_opted_in',
        'whatsapp_opt_in_at',
        'whatsapp_opt_out_at',
        'whatsapp_consent_source',
        'whatsapp_phone_e164',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'email_enabled' => 'boolean',
            'whatsapp_enabled' => 'boolean',
            'whatsapp_opted_in' => 'boolean',
            'whatsapp_opt_in_at' => 'datetime',
            'whatsapp_opt_out_at' => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasActiveWhatsAppConsent(): bool
    {
        return $this->whatsapp_opted_in
            && $this->whatsapp_enabled
            && $this->whatsapp_opt_out_at === null
            && ! empty($this->whatsapp_phone_e164);
    }
}
