<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MaterialChunk extends Model
{
    protected $fillable = ['material_id', 'position', 'content', 'terms', 'length'];
    protected function casts(): array { return ['terms' => 'array']; }
    public function material(): BelongsTo { return $this->belongsTo(Material::class); }
}
