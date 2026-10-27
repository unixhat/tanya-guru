<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiskPrediction extends Model
{
    protected $fillable = ['school_id', 'student_id', 'subject_id', 'status', 'percentile', 'factors', 'recommendation', 'calculated_at'];
    protected function casts(): array { return ['percentile' => 'decimal:2', 'calculated_at' => 'datetime']; }
    public function student(): BelongsTo { return $this->belongsTo(User::class, 'student_id'); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
}
