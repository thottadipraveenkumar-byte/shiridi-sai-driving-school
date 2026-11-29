<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearningLesson extends Model
{
    protected $fillable = [
        'learning_category_id',
        'slug',
        'title',
        'sub_group',
        'summary',
        'content_body',
        'driving_response',
        'image_url',
        'video_url',
        'reference_note',
        'sort_order',
        'is_published',
        'version',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_published' => 'boolean',
            'version' => 'integer',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(LearningCategory::class, 'learning_category_id');
    }
}
