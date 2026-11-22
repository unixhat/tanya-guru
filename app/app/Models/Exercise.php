<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Exercise extends Model
{
    protected $fillable = ['school_id', 'student_id', 'subject_id', 'material_id', 'source', 'title', 'question', 'expected_answer', 'submitted_answer', 'feedback', 'completed_at'];
    protected function casts(): array { return ['completed_at' => 'datetime']; }
    public function student(): BelongsTo { return $this->belongsTo(User::class, 'student_id'); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
    public function material(): BelongsTo { return $this->belongsTo(Material::class); }
}
