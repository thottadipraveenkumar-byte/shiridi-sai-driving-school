<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class CertificateRecord extends Model
{
    protected $fillable = [
        'certificate_number',
        'issued_document_id',
        'course_enrollment_id',
        'student_profile_id',
        'template_version_id',
        'completion_validated_at',
        'completion_evidence_snapshot',
        'is_reissue',
        'replaces_certificate_id',
        'reissue_reason',
        'issued_by',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'completion_validated_at' => 'datetime',
            'completion_evidence_snapshot' => 'array',
            'is_reissue' => 'boolean',
            'issued_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Certificate records are immutable and cannot be modified.'));
        static::deleting(fn () => throw new LogicException('Certificate records cannot be deleted.'));
    }

    public function issuedDocument(): BelongsTo
    {
        return $this->belongsTo(IssuedDocument::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class, 'course_enrollment_id');
    }
}
