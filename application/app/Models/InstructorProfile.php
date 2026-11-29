<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstructorProfile extends Model
{
    protected $fillable = [
        'user_id',
        'employee_code',
        'phone',
        'license_number',
        'specialization',
        'is_available_for_scheduling',
        'bio',
    ];

    protected function casts(): array
    {
        return [
            'is_available_for_scheduling' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
