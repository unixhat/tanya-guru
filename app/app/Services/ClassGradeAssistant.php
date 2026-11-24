<?php

namespace App\Services;

use App\Models\Classroom;
use App\Models\Grade;
use App\Models\ModelPrediction;
use App\Models\RiskPrediction;
use App\Models\Subject;
use App\Models\User;
use App\Support\Terms;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Answers a teacher's question about the grades of the classes they teach. Only that data is sent to Gemini, and
 * students appear in it as codes (S01, S02, ...), so names never leave the application; the codes are turned back into
 * names in the answer. Without Gemini a fixed summary answers the most common questions.
 */
class ClassGradeAssistant
{
    public const INSTRUCTION = 'Kamu membantu guru membaca data nilai kelas yang diajarnya. Jawab hanya dari data yang diberikan dan jangan menebak data yang tidak ada. Siswa ditulis dengan kode seperti S01; tulis kode itu persis seperti di data. Selisih nilai sudah dihitung di data; pakai angka itu, jangan menghitung ulang, dan periksa setiap baris siswa sebelum menjawab. Jawab dalam bahasa Indonesia yang ringkas, tanpa Markdown.';

    public function __construct(private readonly GeminiClient $gemini) {}

    /** @return array{answer: string, provider: string, note: string, subject_id: int} */
    public function answer(User $teacher, int $subjectId, string $question): array
    {
        // Only the classes assigned to this teacher; without an assignment there is no class data to answer from.
        $classIds = DB::table('teaching_assignments')->where('teacher_id', $teacher->id)->pluck('classroom_id')->all();
        $subject = Subject::where('school_id', $teacher->school_id)->findOrFail($subjectId);
        $grades = Grade::with(['student.classroom', 'assessmentType'])
            ->where('school_id', $teacher->school_id)
            ->whereIn('classroom_id', $classIds)
            ->where('subject_id', $subject->id)
            ->orderBy('assessed_at')
            ->get();
        $classes = Classroom::whereIn('id', $classIds)->orderBy('name')->pluck('name')->implode(', ');
        $note = "Data nilai kelas {$classes} · {$subject->name}";
        if ($classIds === []) {
            return ['answer' => 'Anda belum ditetapkan sebagai guru pengampu kelas mana pun, jadi belum ada data nilai yang dapat dibaca.',
                'provider' => 'none', 'note' => 'Belum ada kelas yang diampu', 'subject_id' => $subject->id];
        }

        if ($grades->isEmpty()) {
            return ['answer' => "Belum ada nilai {$subject->name} untuk kelas {$classes}.", 'provider' => 'none',
                'note' => $note, 'subject_id' => $subject->id];
        }

        $students = $grades->pluck('student')->unique('id')->sortBy('name')->values();
        $codes = $students->mapWithKeys(fn (User $student, $i) => [$student->id => sprintf('S%02d', $i + 1)]);
        $table = $this->table($grades, $students, $codes, $subject);

        if ($this->gemini->isConfigured()) {
            try {
                $raw = $this->gemini->generate(self::INSTRUCTION, "Mata pelajaran: {$subject->name}\n\n{$table}\n\nPertanyaan guru:\n{$question}");

                return ['answer' => $this->decode($raw, $students, $codes), 'provider' => 'gemini', 'note' => $note,
                    'subject_id' => $subject->id];
            } catch (Throwable $exception) {
                Log::channel('ai')->warning('Gemini grade question failed; using the fixed summary.', ['exception_class' => $exception::class, 'message' => mb_substr($exception->getMessage(), 0, 300)]);
            }
        }

        return ['answer' => $this->summary($grades, $students, $question, $subject->name), 'provider' => 'summary',
            'note' => $note, 'subject_id' => $subject->id];
    }

    /** Pseudonymised data table: one line per student plus the class average of every assessment. */
    public function table(Collection $grades, Collection $students, Collection $codes, Subject $subject): string
    {
        $risks = RiskPrediction::whereIn('student_id', $students->pluck('id'))->where('subject_id', $subject->id)
            ->pluck('status', 'student_id');
        $model = ModelPrediction::whereIn('student_id', $students->pluck('id'))->get()->keyBy('student_id');
        $label = ['at_risk' => 'perlu perhatian', 'monitor' => 'pantau', 'good' => 'baik'];
        $lines = ['Kode | Kelas | Nilai per jenis penilaian (urut tanggal, dengan selisih penilaian pertama ke terakhir) | Rata-rata | Indikator kelas | Prediksi model'];
        $fmt = fn ($v) => rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');
        foreach ($students as $student) {
            $rows = $grades->where('student_id', $student->id);
            $scores = $rows->groupBy(fn (Grade $g) => $g->assessmentType?->name ?? 'Lainnya')->map(function ($typeRows, $type) use ($fmt) {
                $typeRows = $typeRows->values();
                $text = $type.': '.$typeRows->map(fn (Grade $g) => $g->title.'='.$fmt($g->score))->implode(', ');
                if ($typeRows->count() > 1) {
                    $change = (float) $typeRows->last()->score - (float) $typeRows->first()->score;
                    $text .= ' (selisih '.$typeRows->first()->title.' ke '.$typeRows->last()->title.': '.($change > 0 ? '+' : '').$fmt($change).')';
                }

                return $text;
            })->implode('; ');
            $prediction = $model->get($student->id);
            $lines[] = implode(' | ', [
                $codes[$student->id], $student->classroom?->name, $scores, number_format($rows->avg('score'), 1, '.', ''),
                $label[$risks[$student->id] ?? ''] ?? '-',
                $prediction ? ($prediction->flagged ? 'berisiko' : 'aman').' ('.number_format($prediction->probability, 2, '.', '').')' : '-',
            ]);
        }
        $lines[] = '';
        $lines[] = 'Rata-rata kelas per penilaian: '.$grades->groupBy('title')
            ->map(fn ($rows, $title) => $title.'='.number_format($rows->avg('score'), 1, '.', ''))->implode('; ');

        return implode("\n", $lines);
    }

    public function decode(string $text, Collection $students, Collection $codes): string
    {
        $names = $students->mapWithKeys(fn (User $student) => [$codes[$student->id] => $student->name]);

        return preg_replace_callback('/\bS\d{2}\b/', fn ($m) => $names[$m[0]] ?? $m[0], $text);
    }

    /** Fixed answers for the common questions: who dropped, who is lowest, otherwise the class overview. */
    public function summary(Collection $grades, Collection $students, string $question, string $subject): string
    {
        $terms = Terms::of($question);
        $byStudent = $students->map(function (User $student) use ($grades) {
            $rows = $grades->where('student_id', $student->id)->values();
            $last = $rows->last();
            $previous = $rows->count() > 1 ? $rows[$rows->count() - 2] : null;

            return ['name' => $student->name, 'average' => round($rows->avg('score'), 1), 'last' => $last,
                'drop' => $previous ? round((float) $previous->score - (float) $last->score, 1) : 0.0];
        });

        if (array_intersect($terms, ['turun', 'menurun', 'penurunan', 'anjlok'])) {
            $down = $byStudent->filter(fn ($row) => $row['drop'] > 0)->sortByDesc('drop')->values();
            if ($down->isEmpty()) {
                return "Tidak ada siswa yang nilai {$subject} terakhirnya turun dibanding penilaian sebelumnya.";
            }

            return "Nilai {$subject} yang turun pada penilaian terakhir: ".$down->map(fn ($row) => "{$row['name']} turun "
                .number_format($row['drop'], 1, ',', '.')." poin menjadi ".number_format((float) $row['last']->score, 0)
                ." ({$row['last']->title})")->implode('; ').'.';
        }

        $lowest = $byStudent->sortBy('average')->take(3)->values();
        $text = "Rata-rata {$subject} terendah: ".$lowest->map(fn ($row) => "{$row['name']} "
            .number_format($row['average'], 1, ',', '.'))->implode('; ').'.';
        if (! array_intersect($terms, ['rendah', 'terendah', 'berisiko', 'perhatian', 'lemah'])) {
            $text = 'Rata-rata kelas per penilaian: '.$grades->groupBy('title')->map(fn ($rows, $title) => $title.' '
                .number_format($rows->avg('score'), 1, ',', '.'))->implode('; ').'. '.$text;
        }

        return $text;
    }
}
