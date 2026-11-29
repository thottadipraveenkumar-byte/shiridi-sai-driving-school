<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class Receipt extends Model
{
    protected $fillable = [
        'receipt_number',
        'payment_id',
        'invoice_id',
        'student_profile_id',
        'amount_received',
        'amount_allocated',
        'remaining_balance_snapshot',
        'issued_by',
        'issued_at',
        'snapshot_data',
    ];

    protected function casts(): array
    {
        return [
            'amount_received' => 'decimal:2',
            'amount_allocated' => 'decimal:2',
            'remaining_balance_snapshot' => 'decimal:2',
            'issued_at' => 'datetime',
            'snapshot_data' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Issued receipts are immutable and cannot be modified.'));
        static::deleting(fn () => throw new LogicException('Issued receipts cannot be deleted.'));
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(Payment::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class);
    }
}
