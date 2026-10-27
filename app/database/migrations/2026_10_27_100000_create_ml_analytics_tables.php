<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ml_model_snapshots', function (Blueprint $table) {
            $table->id();
            $table->string('source_label');
            $table->string('model_name');
            $table->string('evaluation_period');
            $table->unsignedInteger('dataset_pairs');
            $table->unsignedInteger('train_students');
            $table->unsignedInteger('test_students');
            $table->unsignedInteger('actual_risk_students');
            $table->decimal('threshold', 5, 3);
            $table->decimal('accuracy', 6, 4);
            $table->decimal('threshold_precision', 6, 4);
            $table->decimal('threshold_recall', 6, 4);
            $table->decimal('threshold_f1', 6, 4);
            $table->decimal('roc_auc', 6, 4);
            $table->decimal('pr_auc', 6, 4);
            $table->unsignedTinyInteger('quota_percent');
            $table->unsignedInteger('quota_flagged_students');
            $table->decimal('quota_precision', 6, 4);
            $table->decimal('quota_recall', 6, 4);
            $table->decimal('quota_f2', 6, 4);
            $table->decimal('model_size_kb', 8, 2);
            $table->decimal('prediction_time_ms', 8, 2);
            $table->timestamps();
        });

        Schema::create('ml_class_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ml_model_snapshot_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('grade_level');
            $table->string('classroom_name', 12);
            $table->unsignedInteger('student_count');
            $table->unsignedInteger('flagged_count');
            $table->unsignedInteger('actual_risk_count');
            $table->timestamps();
            $table->unique(['ml_model_snapshot_id', 'grade_level', 'classroom_name'], 'ml_class_snapshot_unique');
        });

        Schema::create('ml_feature_metrics', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ml_model_snapshot_id')->constrained()->cascadeOnDelete();
            $table->string('feature_code');
            $table->string('feature_name');
            $table->decimal('mean_abs_shap', 8, 4);
            $table->decimal('permutation_pr_auc', 8, 4)->nullable();
            $table->unsignedTinyInteger('rank');
            $table->string('direction')->nullable();
            $table->timestamps();
            $table->unique(['ml_model_snapshot_id', 'feature_code'], 'ml_feature_snapshot_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ml_feature_metrics');
        Schema::dropIfExists('ml_class_metrics');
        Schema::dropIfExists('ml_model_snapshots');
    }
};
