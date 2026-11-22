<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiMessage extends Model
{
    protected $fillable = ['school_id', 'user_id', 'subject_id', 'material_id', 'mode', 'source_note', 'question', 'answer'];
    public function subject(): BelongsTo { return $this->belongsTo(Subject::class); }
    public function material(): BelongsTo { return $this->belongsTo(Material::class); }
}
