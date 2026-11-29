<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuizSet extends Model
{
    protected $fillable = [
        'learning_category_id',
        'title',
        'description',
        'question_count',
        'passing_score_percent',
        'max_attempts',
        'reattempt_cooldown_minutes',
        'randomize_questions',
        'randomize_options',
        'is_published',
        'created_by',
        'updated_by',
    ];

    protected function casts(): array
    {
        return [
            'question_count' => 'integer',
            'passing_score_percent' => 'integer',
            'max_attempts' => 'integer',
            'reattempt_cooldown_minutes' => 'integer',
            'randomize_questions' => 'boolean',
            'randomize_options' => 'boolean',
            'is_published' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(LearningCategory::class, 'learning_category_id');
    }

    public function questions(): HasMany
    {
        return $this->hasMany(QuizQuestion::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(QuizAttempt::class);
    }
}
