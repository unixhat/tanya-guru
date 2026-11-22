<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Subject extends Model
{
    protected $fillable = ['school_id', 'name', 'code', 'ml_feature'];
    public function school(): BelongsTo { return $this->belongsTo(School::class); }
}
