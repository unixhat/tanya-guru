<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Material extends Model
{
    protected $fillable = ['school_id', 'teacher_id', 'classroom_id', 'subject_id', 'title', 'chapter', 'content', 'source_label', 'file_path', 'file_name', 'published_at'];
    protected function casts(): array { return ['published_at' => 'datetime']; }
    public function teacher(): BelongsTo { return $this->belongsTo(User::class, 'teacher_id'); }
    public function classroom(): BelongsTo { return $this->belongsTo(Classroom::class); }
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
    public function chunks(): \Illuminate\Database\Eloquent\Relations\HasMany { return $this->hasMany(MaterialChunk::class)->orderBy('position'); }
}
