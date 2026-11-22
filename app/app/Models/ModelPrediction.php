<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ModelPrediction extends Model
{
    protected $fillable = ['school_id', 'student_id', 'probability', 'flagged', 'status', 'needs_review', 'lowest_subjects',
        'recommendation', 'features', 'model_name', 'calculated_at'];
    protected function casts(): array
    {
        return ['probability' => 'float', 'flagged' => 'boolean', 'needs_review' => 'boolean', 'lowest_subjects' => 'array',
            'features' => 'array', 'calculated_at' => 'datetime'];
    }
    public function student(): BelongsTo { return $this->belongsTo(User::class, 'student_id'); }
}
