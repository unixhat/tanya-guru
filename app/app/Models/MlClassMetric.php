<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MlClassMetric extends Model
{
    protected $guarded = [];

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(MlModelSnapshot::class, 'ml_model_snapshot_id');
    }
}
