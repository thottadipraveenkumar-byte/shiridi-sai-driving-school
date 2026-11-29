<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class DocumentTemplateVersion extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'document_template_id',
        'version_number',
        'name',
        'paper_size',
        'orientation',
        'header_text',
        'footer_text',
        'body_intro',
        'layout_config',
        'effective_date',
        'change_reason',
        'created_by',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'layout_config' => 'array',
            'effective_date' => 'date',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Template versions are immutable and cannot be modified.'));
        static::deleting(fn () => throw new LogicException('Template versions cannot be deleted.'));
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(DocumentTemplate::class, 'document_template_id');
    }
}
