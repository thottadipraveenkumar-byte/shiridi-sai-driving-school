<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class InvoiceDiscount extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'invoice_id',
        'discount_type',
        'discount_value',
        'calculated_amount',
        'reason',
        'authorized_by',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'calculated_amount' => 'decimal:2',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Approved discounts cannot be silently edited.'));
        static::deleting(fn () => throw new LogicException('Approved discounts cannot be deleted.'));
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function authorizer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'authorized_by');
    }
}
