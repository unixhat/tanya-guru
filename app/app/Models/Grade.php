<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Grade extends Model
{
    protected $fillable = ['school_id', 'student_id', 'teacher_id', 'classroom_id', 'subject_id', 'assessment_type_id', 'title', 'score', 'assessed_at', 'notes'];
    protected function casts(): array { return ['score' => 'decimal:2', 'assessed_at' => 'date']; }
    public function student(): BelongsTo { return $this->belongsTo(User::class, 'student_id'); }
    public function teacher(): BelongsTo { return $this->belongsTo(User::class, 'teacher_id'); }
    public function classroom(): BelongsTo { return $this->belongsTo(Classroom::class); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
    public function assessmentType(): BelongsTo { return $this->belongsTo(AssessmentType::class); }
}
