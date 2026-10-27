<?php

namespace App\Services;

use App\Models\Grade;
use App\Models\RiskPrediction;
use App\Models\User;
use Illuminate\Support\Collection;

class RiskService
{
    public function refreshClass(int $schoolId, int $classroomId, int $subjectId): void
    {
        $students = User::query()
            ->where('school_id', $schoolId)
            ->where('classroom_id', $classroomId)
            ->where('role', 'student')
            ->where('active', true)
            ->get();

        $averages = $students->mapWithKeys(function (User $student) use ($subjectId) {
            $average = Grade::where('student_id', $student->id)->where('subject_id', $subjectId)->avg('score');
            return [$student->id => $average === null ? null : round((float) $average, 2)];
        });

        $ranked = $averages->filter(fn ($value) => $value !== null)->sort()->keys()->values();
        $count = max($ranked->count(), 1);

        $students->each(function (User $student) use ($averages, $ranked, $count, $schoolId, $subjectId) {
            $average = $averages[$student->id];
            $position = $ranked->search($student->id);
            $percentile = $position === false ? null : round((($position + 1) / $count) * 100, 2);
            $status = $average === null ? 'monitor' : ($percentile <= 25 ? 'at_risk' : ($percentile <= 40 ? 'monitor' : 'good'));
            $factors = $average === null
                ? 'Data nilai belum cukup untuk menghitung indikator.'
                : 'Rata-rata saat ini '.number_format($average, 1, ',', '.').'; posisi relatif dihitung dari nilai kelas terbaru.';
            $recommendation = $status === 'at_risk'
                ? 'Prioritaskan latihan personal dan tinjau materi yang nilainya paling rendah.'
                : ($status === 'monitor' ? 'Pantau penilaian berikutnya dan selesaikan latihan yang disarankan.' : 'Pertahankan ritme belajar saat ini.');

            RiskPrediction::updateOrCreate(
                ['student_id' => $student->id, 'subject_id' => $subjectId],
                [
                    'school_id' => $schoolId,
                    'status' => $status,
                    'percentile' => $percentile,
                    'factors' => $factors,
                    'recommendation' => $recommendation,
                    'calculated_at' => now(),
                ],
            );
        });
    }

    public function forStudent(User $student): Collection
    {
        return RiskPrediction::with('subject')
            ->where('student_id', $student->id)
            ->orderByRaw("CASE status WHEN 'at_risk' THEN 1 WHEN 'monitor' THEN 2 ELSE 3 END")
            ->get();
    }
}
