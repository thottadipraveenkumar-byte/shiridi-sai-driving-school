<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Invoice extends Model
{
    protected $fillable = [
        'invoice_number',
        'course_enrollment_id',
        'student_profile_id',
        'registration_number_snapshot',
        'course_name_snapshot',
        'course_fee_snapshot',
        'invoice_date',
        'status',
        'original_amount',
        'notes',
        'issued_at',
        'issued_by',
        'cancelled_at',
        'cancelled_by',
        'cancellation_reason',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'course_fee_snapshot' => 'decimal:2',
            'original_amount' => 'decimal:2',
            'invoice_date' => 'date',
            'status' => InvoiceStatus::class,
            'issued_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class, 'course_enrollment_id');
    }

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvoiceItem::class);
    }

    public function discounts(): HasMany
    {
        return $this->hasMany(InvoiceDiscount::class)->latest('id');
    }

    public function allocations(): HasMany
    {
        return $this->hasMany(PaymentAllocation::class)->latest('id');
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(Refund::class)->latest('id');
    }

    public function adjustments(): HasMany
    {
        return $this->hasMany(FinancialAdjustment::class)->latest('id');
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(Receipt::class)->latest('id');
    }
}
