<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EnrollmentComponent extends Model
{
    protected $fillable = [
        'course_enrollment_id',
        'source_component_id',
        'code',
        'name',
        'component_type',
        'is_applicable',
        'is_required',
        'required_sessions',
        'required_minutes',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'is_applicable' => 'boolean',
            'is_required' => 'boolean',
            'required_sessions' => 'integer',
            'required_minutes' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class, 'course_enrollment_id');
    }
}
