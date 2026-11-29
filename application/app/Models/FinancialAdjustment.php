<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class FinancialAdjustment extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'adjustment_number',
        'invoice_id',
        'course_enrollment_id',
        'adjustment_type',
        'direction',
        'amount',
        'reason',
        'authorized_by',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Financial adjustments are immutable and cannot be modified.'));
        static::deleting(fn () => throw new LogicException('Financial adjustments cannot be deleted.'));
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
