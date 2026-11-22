<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Assignment extends Model
{
    protected $fillable = ['school_id', 'teacher_id', 'classroom_id', 'subject_id', 'assessment_type_id', 'title', 'description', 'attachment_path', 'attachment_name', 'due_at', 'status'];
    protected function casts(): array { return ['due_at' => 'datetime']; }
    public function teacher(): BelongsTo { return $this->belongsTo(User::class, 'teacher_id'); }
    public function classroom(): BelongsTo { return $this->belongsTo(Classroom::class); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
    public function assessmentType(): BelongsTo { return $this->belongsTo(AssessmentType::class); }
    public function submissions(): HasMany { return $this->hasMany(Submission::class); }
}
