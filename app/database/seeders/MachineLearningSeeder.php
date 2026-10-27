<?php

namespace Database\Seeders;

use App\Models\MlClassMetric;
use App\Models\MlFeatureMetric;
use App\Models\MlModelSnapshot;
use Illuminate\Database\Seeder;
use RuntimeException;

class MachineLearningSeeder extends Seeder
{
    public function run(): void
    {
        $summary = collect($this->csv('dataset_summary.csv'))->keyBy('_row');
        $partitions = collect($this->csv('data_partitions.csv'))->keyBy('_row');
        $metrics = collect($this->csv('model_metrics.csv'))->firstWhere('model', 'SVC (RBF) (tuned)');
        $quota = collect($this->csv('operational_rules.csv'))->first(
            fn (array $row) => $row['model'] === 'SVC (RBF)'
                && $row['set'] === 'uji 2024/2025'
                && $row['aturan'] === 'kuota 25% per tingkat'
        );
        $deployment = collect($this->csv('deployment_metrics.csv'))->pluck('nilai', '_row');
        $classes = collect($this->csv('class_metrics.csv'));

        if (! $metrics || ! $quota || ! $summary->has('berisiko') || ! $partitions->has('X_train')) {
            throw new RuntimeException('Machine-learning aggregate sources are incomplete.');
        }

        $totalClass = $classes->firstWhere('tingkat', 'Total');
        $snapshot = MlModelSnapshot::updateOrCreate(
            ['source_label' => 'Pembelajaran Mesin Tugas 04 · agregat anonim'],
            [
                'model_name' => $deployment['model'],
                'evaluation_period' => '2024/2025',
                'dataset_pairs' => (int) $summary['berisiko']['count'],
                'train_students' => (int) $partitions['X_train']['baris'],
                'test_students' => (int) $partitions['X_test']['baris'],
                'actual_risk_students' => (int) $totalClass['berisiko_aktual'],
                'threshold' => (float) $metrics['ambang'],
                'accuracy' => (float) $metrics['accuracy'],
                'threshold_precision' => (float) $metrics['precision_berisiko'],
                'threshold_recall' => (float) $metrics['recall_berisiko'],
                'threshold_f1' => (float) $metrics['f1_berisiko'],
                'roc_auc' => (float) $metrics['roc_auc'],
                'pr_auc' => (float) $metrics['pr_auc'],
                'quota_percent' => 25,
                'quota_flagged_students' => (int) $quota['ditandai'],
                'quota_precision' => (float) $quota['precision'],
                'quota_recall' => (float) $quota['recall'],
                'quota_f2' => (float) $quota['f2'],
                'model_size_kb' => (float) $deployment['ukuran_file_kb'],
                'prediction_time_ms' => (float) $deployment['waktu_prediksi_ms'],
            ],
        );

        foreach ($classes->where('tingkat', '!=', 'Total') as $row) {
            MlClassMetric::updateOrCreate(
                [
                    'ml_model_snapshot_id' => $snapshot->id,
                    'grade_level' => (int) $row['tingkat'],
                    'classroom_name' => $row['rombel'],
                ],
                [
                    'student_count' => (int) $row['siswa'],
                    'flagged_count' => (int) $row['ditandai'],
                    'actual_risk_count' => (int) $row['berisiko_aktual'],
                ],
            );
        }

        $directions = collect($this->csv('feature_direction.csv'))->keyBy('fitur');
        $names = [
            'mapel_pai' => 'Pendidikan Agama Islam', 'mapel_bjawa' => 'Bahasa Jawa',
            'mapel_inf' => 'Informatika', 'mapel_ipa' => 'IPA', 'mapel_bing' => 'Bahasa Inggris',
            'mapel_mtk' => 'Matematika', 'mapel_ips' => 'IPS', 'mapel_seni' => 'Seni Budaya',
            'rombel' => 'Rombel', 'mapel_barab' => 'Bahasa Arab', 'tingkat' => 'Tingkat kelas',
            'kuartil_bawah_t' => 'Kuartil sebelumnya', 'mapel_nu' => 'Ke-NU-an',
            'mapel_bind' => 'Bahasa Indonesia', 'mapel_pkn' => 'PPKn', 'mapel_pjok' => 'PJOK',
        ];

        foreach ($this->csv('feature_importance.csv') as $row) {
            $code = $row['_row'];
            MlFeatureMetric::updateOrCreate(
                ['ml_model_snapshot_id' => $snapshot->id, 'feature_code' => $code],
                [
                    'feature_name' => $names[$code] ?? $code,
                    'mean_abs_shap' => (float) $row['mean_abs_shap'],
                    'permutation_pr_auc' => (float) $row['permutation_pr_auc'],
                    'rank' => (int) $row['peringkat_mean_abs_shap'],
                    'direction' => $directions->get($code)['arah'] ?? null,
                ],
            );
        }
    }

    /** @return array<int, array<string, string>> */
    private function csv(string $file): array
    {
        $path = database_path('data/ml/'.$file);
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Cannot read '.$path);
        }
        $headers = fgetcsv($handle);
        $headers = array_map(fn ($header) => $header === '' ? '_row' : $header, $headers);
        $rows = [];
        while (($values = fgetcsv($handle)) !== false) {
            if (count($values) === count($headers)) {
                $rows[] = array_combine($headers, $values);
            }
        }
        fclose($handle);

        return $rows;
    }
}
