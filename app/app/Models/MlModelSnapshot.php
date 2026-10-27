<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class MlModelSnapshot extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'threshold' => 'decimal:3',
            'accuracy' => 'decimal:4',
            'threshold_precision' => 'decimal:4',
            'threshold_recall' => 'decimal:4',
            'threshold_f1' => 'decimal:4',
            'roc_auc' => 'decimal:4',
            'pr_auc' => 'decimal:4',
            'quota_precision' => 'decimal:4',
            'quota_recall' => 'decimal:4',
            'quota_f2' => 'decimal:4',
            'model_size_kb' => 'decimal:2',
            'prediction_time_ms' => 'decimal:2',
        ];
    }

    public function classMetrics(): HasMany
    {
        return $this->hasMany(MlClassMetric::class);
    }

    public function featureMetrics(): HasMany
    {
        return $this->hasMany(MlFeatureMetric::class);
    }
}
