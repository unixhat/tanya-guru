<?php

namespace App\Services;

use App\Models\AssessmentType;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\User;
use Dompdf\Dompdf;
use Dompdf\Options;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Class grade report for the school admin: the final score per student and subject, weighted by the school's assessment
 * types (only the types that already have a score count), exported as Excel (.xlsx) or PDF.
 */
class GradeReportService
{
    /** @return array{classroom: Classroom, subjects: \Illuminate\Support\Collection, rows: \Illuminate\Support\Collection, weights: \Illuminate\Support\Collection, grades: \Illuminate\Support\Collection} */
    public function build(Classroom $classroom): array
    {
        $weights = AssessmentType::where('school_id', $classroom->school_id)->pluck('weight', 'id')->map(fn ($w) => (float) $w);
        $grades = Grade::with(['student', 'subject', 'assessmentType'])->where('classroom_id', $classroom->id)
            ->orderBy('assessed_at')->get();
        $subjects = Subject::whereIn('id', $grades->pluck('subject_id')->unique())->orderBy('name')->get();
        $students = User::where('classroom_id', $classroom->id)->where('role', 'student')->orderBy('name')->get();

        $rows = $students->map(function (User $student) use ($grades, $subjects, $weights) {
            $scores = $subjects->mapWithKeys(function (Subject $subject) use ($grades, $student, $weights) {
                $byType = $grades->where('student_id', $student->id)->where('subject_id', $subject->id)
                    ->groupBy('assessment_type_id')->map(fn ($rows) => $rows->avg('score'));
                $weightSum = $byType->keys()->sum(fn ($typeId) => $weights[$typeId] ?? 0);
                $final = $weightSum > 0
                    ? $byType->map(fn ($avg, $typeId) => $avg * ($weights[$typeId] ?? 0))->sum() / $weightSum
                    : null;

                return [$subject->id => $final === null ? null : round($final, 1)];
            });
            $present = $scores->filter(fn ($v) => $v !== null);

            return ['student' => $student, 'scores' => $scores,
                'average' => $present->isEmpty() ? null : round($present->avg(), 1)];
        });

        return compact('classroom', 'subjects', 'rows', 'weights', 'grades');
    }

    public function xlsx(Classroom $classroom): string
    {
        $report = $this->build($classroom);
        $book = new Spreadsheet;
        $sheet = $book->getActiveSheet()->setTitle('Rekap');
        $sheet->fromArray(['Laporan Nilai Kelas '.$classroom->name.' - '.$classroom->school->name], null, 'A1');
        $sheet->fromArray(['Nilai akhir per mata pelajaran, dibobot sesuai jenis penilaian sekolah.'], null, 'A2');
        $header = array_merge(['No', 'Nama siswa'], $report['subjects']->pluck('name')->all(), ['Rata-rata']);
        $sheet->fromArray($header, null, 'A4');
        foreach ($report['rows']->values() as $i => $row) {
            $sheet->fromArray(array_merge([$i + 1, $row['student']->name],
                $report['subjects']->map(fn ($s) => $row['scores'][$s->id])->all(), [$row['average']]), null, 'A'.(5 + $i));
        }
        $sheet->getStyle('A4:'.$sheet->getHighestColumn().'4')->getFont()->setBold(true);
        foreach (range(1, count($header)) as $col) {
            $sheet->getColumnDimensionByColumn($col)->setAutoSize(true);
        }

        $detail = $book->createSheet()->setTitle('Detail');
        $detail->fromArray(['Tanggal', 'Siswa', 'Mata pelajaran', 'Jenis', 'Penilaian', 'Nilai'], null, 'A1');
        foreach ($report['grades']->values() as $i => $grade) {
            $detail->fromArray([$grade->assessed_at->format('Y-m-d'), $grade->student->name, $grade->subject->name,
                $grade->assessmentType->name, $grade->title, (float) $grade->score], null, 'A'.(2 + $i));
        }
        $detail->getStyle('A1:F1')->getFont()->setBold(true);

        $path = tempnam(sys_get_temp_dir(), 'rekap');
        (new Xlsx($book))->save($path);

        return $path;
    }

    public function pdf(Classroom $classroom): string
    {
        $options = new Options;
        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');
        $pdf = new Dompdf($options);
        $pdf->loadHtml(view('admin.report-pdf', $this->build($classroom))->render());
        $pdf->setPaper('A4', 'landscape');
        $pdf->render();

        return $pdf->output();
    }
}
