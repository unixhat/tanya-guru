<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MlFeatureMetric extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'mean_abs_shap' => 'decimal:4',
            'permutation_pr_auc' => 'decimal:4',
        ];
    }

    public function snapshot(): BelongsTo
    {
        return $this->belongsTo(MlModelSnapshot::class, 'ml_model_snapshot_id');
    }
}
