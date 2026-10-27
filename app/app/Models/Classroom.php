<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Classroom extends Model
{
    protected $fillable = ['school_id', 'name', 'grade_level'];

    public function school(): BelongsTo { return $this->belongsTo(School::class); }
    public function students(): HasMany { return $this->hasMany(User::class); }
}
