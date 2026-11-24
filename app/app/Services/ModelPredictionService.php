<?php

namespace App\Services;

use App\Models\Grade;
use App\Models\ModelPrediction;
use App\Models\Subject;
use App\Models\User;
use App\Notifications\TanyaNotice;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Early warning from the machine-learning model of the Pembelajaran Mesin course (Tuned SVC, served by the internal
 * prediction API). For every student of grade 7 and 8 the current average per subject becomes the model input; the API
 * flags the 25% with the highest probability per grade, and each flagged student and their teachers get a notice.
 */
class ModelPredictionService
{
    public const MIN_SUBJECTS = 7;

    /** Decision threshold of the model (model_metadata.json); the API returns it as `ambang`. */
    public const THRESHOLD = 0.20;

    public function __construct(private readonly HttpFactory $http) {}

    public function isConfigured(): bool
    {
        return filled(config('services.ml.url'));
    }

    /** @return array{students: int, predicted: int, flagged: int, skipped: int, notified: int} */
    public function run(int $schoolId): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Alamat API prediksi belum diatur.');
        }
        $students = User::with('classroom')->where('school_id', $schoolId)->where('role', 'student')->where('active', true)
            ->whereHas('classroom', fn ($q) => $q->whereIn('grade_level', [7, 8]))->orderBy('id')->get();
        $features = $this->features($schoolId, $students);
        $eligible = $features->filter(fn ($item) => $this->filled($item) >= self::MIN_SUBJECTS);
        $result = ['students' => $students->count(), 'predicted' => 0, 'flagged' => 0,
            'skipped' => $students->count() - $eligible->count(), 'notified' => 0];
        if ($eligible->isEmpty()) {
            return $result;
        }

        $batch = $this->post('/predict_batch', $eligible->values()->all());
        $ids = $eligible->keys()->values();
        $previous = ModelPrediction::whereIn('student_id', $ids)->pluck('flagged', 'student_id');
        $modelName = (string) ($this->http->timeout(10)->get($this->url('/health'))->json('model') ?: 'SVC (RBF)');

        // All API calls happen before the transaction, so no database transaction stays open while waiting on the network.
        $details = collect($batch['hasil'])->mapWithKeys(fn ($row) => [$row['urutan'] => $this->post('/predict', $eligible[$ids[$row['urutan']]])]);

        DB::transaction(function () use ($batch, $ids, $eligible, $students, $schoolId, $previous, $modelName, $details, &$result) {
            foreach ($batch['hasil'] as $row) {
                $studentId = $ids[$row['urutan']];
                $item = $eligible[$studentId];
                $detail = $details[$row['urutan']];
                $flagged = (bool) $row['ditandai'];
                ModelPrediction::updateOrCreate(['student_id' => $studentId], [
                    'school_id' => $schoolId,
                    'probability' => $row['probabilitas_berisiko'],
                    'flagged' => $flagged,
                    'status' => $flagged ? 'Berisiko (kuota 25% per tingkat)' : $detail['status'],
                    'needs_review' => (bool) $detail['perlu_tinjauan_manual'],
                    'lowest_subjects' => $detail['mapel_terendah'],
                    'recommendation' => $flagged ? $this->quotaAdvice((float) $row['probabilitas_berisiko'], $detail) : $detail['rekomendasi'],
                    'features' => $item,
                    'model_name' => $modelName,
                    'calculated_at' => now(),
                ]);
                $result['predicted']++;
                if ($flagged) {
                    $result['flagged']++;
                    if (! ($previous[$studentId] ?? false)) {
                        $result['notified'] += $this->notify($students->firstWhere('id', $studentId), $detail['mapel_terendah'],
                            (float) $row['probabilitas_berisiko'] >= (float) ($detail['ambang'] ?? self::THRESHOLD));
                    }
                }
            }
        });

        return $result;
    }

    /**
     * Model input per student: grade level, class letter, the average of each subject mapped to a model feature, and
     * whether the student's overall average sits in the lowest 25% of their grade level (kuartil_bawah_t).
     *
     * @return Collection<int, array<string, mixed>> keyed by student id
     */
    public function features(int $schoolId, Collection $students): Collection
    {
        $subjects = Subject::where('school_id', $schoolId)->whereNotNull('ml_feature')->pluck('ml_feature', 'id');
        $averages = Grade::whereIn('student_id', $students->pluck('id'))->whereIn('subject_id', $subjects->keys())
            ->selectRaw('student_id, subject_id, AVG(score) as average')->groupBy('student_id', 'subject_id')->get()
            ->groupBy('student_id');

        $items = $students->mapWithKeys(function (User $student) use ($subjects, $averages) {
            $item = [
                'tingkat' => (int) $student->classroom->grade_level,
                'rombel' => strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $student->classroom->name), -1) ?: 'A'),
                'kuartil_bawah_t' => 0,
            ];
            foreach ($averages->get($student->id, collect()) as $row) {
                $item[$subjects[$row->subject_id]] = round((float) $row->average, 1);
            }

            return [$student->id => $item];
        });

        foreach ($items->groupBy('tingkat', true) as $group) {
            $overall = $group->map(fn ($item) => $this->overall($item))->filter(fn ($v) => $v !== null)->sort();
            $cut = (int) max(1, round($overall->count() * 0.25));
            foreach ($overall->keys()->take($cut) as $studentId) {
                $item = $items[$studentId];
                $item['kuartil_bawah_t'] = 1;
                $items[$studentId] = $item;
            }
        }

        return $items;
    }

    private function overall(array $item): ?float
    {
        $values = array_values(array_filter($item, fn ($v, $k) => str_starts_with($k, 'mapel_'), ARRAY_FILTER_USE_BOTH));

        return $values ? array_sum($values) / count($values) : null;
    }

    private function filled(array $item): int
    {
        return count(array_filter(array_keys($item), fn ($k) => str_starts_with($k, 'mapel_')));
    }

    /** Advice for a student flagged by the 25% quota; the API's own advice is written for the 0.20 threshold. */
    private function quotaAdvice(float $probability, array $detail): string
    {
        $focus = implode(', ', $detail['mapel_terendah']);
        $text = "Termasuk 25% siswa dengan probabilitas tertinggi di tingkatnya, sehingga ditandai untuk pendampingan; fokus mapel {$focus}.";
        if ($probability < 0.2) {
            $text .= ' Probabilitasnya masih di bawah ambang 0,20, jadi wali kelas meninjau dulu sebelum pendampingan dimulai.';
        }

        return $text;
    }

    /**
     * Teachers of the class always get the notice. The student gets it only when the probability reaches the model
     * threshold; below it the student was flagged by the 25% quota alone, so the homeroom teacher reviews first.
     */
    private function notify(User $student, array $lowest, bool $aboveThreshold): int
    {
        $focus = implode(', ', $lowest);
        if ($aboveThreshold) {
            $student->notify(new TanyaNotice(
                'Peringatan dini',
                "Model memperkirakan kamu perlu pendampingan semester depan. Fokuskan latihan pada {$focus}.",
                route('student.exercises', absolute: false),
            ));
        }
        $teachers = User::whereIn('id', DB::table('teaching_assignments')->where('classroom_id', $student->classroom_id)
            ->pluck('teacher_id'))->get();
        $body = $aboveThreshold
            ? "Model menandai {$student->name} ({$student->classroom->name}) berisiko. Mata pelajaran terendah: {$focus}."
            : "{$student->name} ({$student->classroom->name}) masuk kuota 25% tetapi probabilitasnya di bawah ambang; "
                ."tinjau dulu sebelum siswa diberi tahu. Mata pelajaran terendah: {$focus}.";
        foreach ($teachers as $teacher) {
            $teacher->notify(new TanyaNotice('Peringatan dini: '.$student->name, $body,
                route('teacher.students.show', $student, absolute: false)));
        }

        return ($aboveThreshold ? 1 : 0) + $teachers->count();
    }

    private function post(string $path, array $body): array
    {
        $response = $this->http->acceptJson()->timeout(20)->connectTimeout(5)->post($this->url($path), $body);
        $response->throw();

        return $response->json();
    }

    private function url(string $path): string
    {
        return rtrim((string) config('services.ml.url'), '/').$path;
    }
}
