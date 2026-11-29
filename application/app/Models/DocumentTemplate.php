<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DocumentTemplate extends Model
{
    protected $fillable = [
        'code',
        'name',
        'document_type',
        'paper_size',
        'orientation',
        'current_version',
        'header_text',
        'footer_text',
        'body_intro',
        'layout_config',
        'effective_date',
        'is_active',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'current_version' => 'integer',
            'layout_config' => 'array',
            'effective_date' => 'date',
            'is_active' => 'boolean',
        ];
    }

    public function versions(): HasMany
    {
        return $this->hasMany(DocumentTemplateVersion::class)->orderByDesc('version_number');
    }

    public function latestVersion(): ?DocumentTemplateVersion
    {
        return $this->versions()->first();
    }
}
