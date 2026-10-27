<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AssessmentType extends Model
{
    protected $fillable = ['school_id', 'name', 'weight'];
    protected function casts(): array { return ['weight' => 'decimal:2']; }
}
