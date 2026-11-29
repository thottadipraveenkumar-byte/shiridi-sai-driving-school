<?php

namespace App\Models;

use App\Enums\DocumentType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use LogicException;

class IssuedDocument extends Model
{
    protected $fillable = [
        'document_number',
        'document_type',
        'version_number',
        'document_template_id',
        'template_version_id',
        'template_version_number',
        'student_profile_id',
        'course_enrollment_id',
        'source_type',
        'source_id',
        'paper_size',
        'orientation',
        'snapshot_data',
        'storage_path',
        'replaces_document_id',
        'reissue_reason',
        'issued_by',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'version_number' => 'integer',
            'template_version_number' => 'integer',
            'snapshot_data' => 'array',
            'issued_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Issued documents are immutable and cannot be silently modified.'));
        static::deleting(fn () => throw new LogicException('Issued documents cannot be deleted.'));
    }

    public function studentProfile(): BelongsTo
    {
        return $this->belongsTo(StudentProfile::class);
    }

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(CourseEnrollment::class, 'course_enrollment_id');
    }

    public function templateVersion(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplateVersion::class, 'template_version_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function certificateRecord(): HasOne
    {
        return $this->hasOne(CertificateRecord::class);
    }
}
