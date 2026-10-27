<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\AssessmentType;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\Material;
use App\Models\MlModelSnapshot;
use App\Models\RiskPrediction;
use App\Models\Submission;
use App\Models\Subject;
use App\Models\User;
use App\Services\MaterialTextExtractor;
use App\Services\RiskService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TeacherController extends Controller
{
    public function dashboard(Request $request): View
    {
        $teacher = $request->user();
        $classIds = $this->classIds($teacher);
        $studentIds = User::whereIn('classroom_id', $classIds)->where('role', 'student')->pluck('id');
        $scoreTrend = Grade::where('teacher_id', $teacher->id)
            ->whereIn('student_id', $studentIds)
            ->where('subject_id', $teacher->subject_id)
            ->get()
            ->groupBy('title')
            ->map(fn ($rows, $title) => ['title' => $title, 'average' => round($rows->avg('score'), 1)])
            ->sortBy(function ($row) {
                $position = array_search($row['title'], ['Harian 1', 'Tugas 1', 'Keterampilan 1', 'Harian 2']);
                return $position === false ? 99 : $position;
            })
            ->values();
        $atRisk = RiskPrediction::with(['student.classroom', 'subject'])
            ->whereIn('student_id', $studentIds)
            ->where('status', 'at_risk')
            ->get()
            ->unique('student_id')
            ->take(6)
            ->values();

        return view('teacher.dashboard', [
            'studentCount' => User::whereIn('classroom_id', $classIds)->where('role', 'student')->count(),
            'riskCount' => RiskPrediction::whereIn('student_id', $studentIds)->where('status', 'at_risk')->distinct()->count('student_id'),
            'pendingCount' => Submission::whereIn('assignment_id', Assignment::where('teacher_id', $teacher->id)->select('id'))->whereNull('score')->count(),
            'recentAssignments' => Assignment::with(['classroom', 'subject'])->withCount('submissions')->where('teacher_id', $teacher->id)->latest()->take(5)->get(),
            'atRisk' => $atRisk,
            'scoreTrend' => $scoreTrend,
            'snapshot' => MlModelSnapshot::latest()->first(),
        ]);
    }

    public function grades(Request $request): View
    {
        $teacher = $request->user();
        $context = $this->context($request, $teacher);
        return view('teacher.grades', $context + [
            'students' => User::where('school_id', $teacher->school_id)->where('classroom_id', $context['classroom']->id)->where('role', 'student')->orderBy('name')->get(),
            'gradeRows' => Grade::with(['student', 'assessmentType'])->where('teacher_id', $teacher->id)->where('classroom_id', $context['classroom']->id)->where('subject_id', $context['subject']->id)->latest('assessed_at')->take(30)->get(),
            'assessmentTypes' => AssessmentType::where('school_id', $teacher->school_id)->orderBy('id')->get(),
        ]);
    }

    public function storeGrades(Request $request, RiskService $riskService): RedirectResponse
    {
        $teacher = $request->user();
        $classIds = $this->classIds($teacher);
        $data = $request->validate([
            'classroom_id' => ['required', Rule::in($classIds)],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $teacher->school_id)],
            'assessment_type_id' => ['required', Rule::exists('assessment_types', 'id')->where('school_id', $teacher->school_id)],
            'title' => ['required', 'string', 'max:120'],
            'assessed_at' => ['required', 'date'],
            'scores' => ['required', 'array'],
            'scores.*' => ['nullable', 'numeric', 'between:0,100'],
        ]);

        DB::transaction(function () use ($data, $teacher) {
            foreach ($data['scores'] as $studentId => $score) {
                if ($score === null || $score === '') {
                    continue;
                }
                $student = User::where('school_id', $teacher->school_id)->where('classroom_id', $data['classroom_id'])->where('role', 'student')->findOrFail($studentId);
                Grade::updateOrCreate(
                    ['student_id' => $student->id, 'subject_id' => $data['subject_id'], 'assessment_type_id' => $data['assessment_type_id'], 'title' => $data['title']],
                    [
                        'school_id' => $teacher->school_id, 'teacher_id' => $teacher->id, 'classroom_id' => $data['classroom_id'],
                        'score' => $score, 'assessed_at' => $data['assessed_at'],
                    ],
                );
            }
        });
        $riskService->refreshClass($teacher->school_id, (int) $data['classroom_id'], (int) $data['subject_id']);
        return back()->with('success', 'Nilai tersimpan dan indikator siswa diperbarui.');
    }

    public function materials(Request $request): View
    {
        $teacher = $request->user();
        return view('teacher.materials', [
            'materials' => Material::with(['classroom', 'subject'])->where('teacher_id', $teacher->id)->latest()->get(),
            'classrooms' => Classroom::whereIn('id', $this->classIds($teacher))->orderBy('name')->get(),
            'subjects' => Subject::where('school_id', $teacher->school_id)->orderBy('name')->get(),
        ]);
    }

    public function storeMaterial(Request $request, MaterialTextExtractor $extractor): RedirectResponse
    {
        $teacher = $request->user();
        $data = $request->validate([
            'classroom_id' => ['required', Rule::in($this->classIds($teacher))],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $teacher->school_id)],
            'title' => ['required', 'string', 'max:150'],
            'chapter' => ['nullable', 'string', 'max:100'],
            'source_label' => ['nullable', 'string', 'max:180'],
            'content' => ['nullable', 'string', 'max:100000'],
            'file' => ['nullable', 'file', 'mimes:pdf,docx,txt', 'max:10240'],
        ]);
        if (! $request->filled('content') && ! $request->hasFile('file')) {
            return back()->withErrors(['content' => 'Isi materi atau berkas wajib diisi.'])->withInput();
        }
        $path = null;
        $content = trim((string) ($data['content'] ?? ''));
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $content = trim($content."\n\n".$extractor->extract($file->getRealPath(), $file->extension()));
            $path = $file->store('materials');
        }
        Material::create([
            ...$data, 'school_id' => $teacher->school_id, 'teacher_id' => $teacher->id,
            'content' => $content, 'file_path' => $path, 'published_at' => now(),
        ]);
        return back()->with('success', 'Materi diterbitkan dan siap dipakai Tanya AI.');
    }

    public function destroyMaterial(Request $request, Material $material): RedirectResponse
    {
        abort_unless($material->teacher_id === $request->user()->id, 403);
        $material->delete();
        return back()->with('success', 'Materi dihapus.');
    }

    public function assignments(Request $request): View
    {
        $teacher = $request->user();
        return view('teacher.assignments', [
            'assignments' => Assignment::with(['classroom', 'subject', 'assessmentType', 'submissions.student'])->where('teacher_id', $teacher->id)->latest('due_at')->get(),
            'classrooms' => Classroom::whereIn('id', $this->classIds($teacher))->orderBy('name')->get(),
            'subjects' => Subject::where('school_id', $teacher->school_id)->orderBy('name')->get(),
            'assessmentTypes' => AssessmentType::where('school_id', $teacher->school_id)->orderBy('id')->get(),
        ]);
    }

    public function storeAssignment(Request $request): RedirectResponse
    {
        $teacher = $request->user();
        $data = $request->validate([
            'classroom_id' => ['required', Rule::in($this->classIds($teacher))],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $teacher->school_id)],
            'assessment_type_id' => ['required', Rule::exists('assessment_types', 'id')->where('school_id', $teacher->school_id)],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:10000'],
            'due_at' => ['required', 'date', 'after:now'],
        ]);
        Assignment::create($data + ['school_id' => $teacher->school_id, 'teacher_id' => $teacher->id, 'status' => 'published']);
        return back()->with('success', 'Tugas diterbitkan.');
    }

    public function destroyAssignment(Request $request, Assignment $assignment): RedirectResponse
    {
        abort_unless($assignment->teacher_id === $request->user()->id, 403);
        $assignment->delete();
        return back()->with('success', 'Tugas dihapus.');
    }

    public function gradeSubmission(Request $request, Submission $submission): RedirectResponse
    {
        abort_unless($submission->assignment->teacher_id === $request->user()->id, 403);
        $data = $request->validate(['score' => ['required', 'numeric', 'between:0,100'], 'feedback' => ['nullable', 'string', 'max:2000']]);
        $submission->update($data);
        return back()->with('success', 'Jawaban siswa sudah dinilai.');
    }

    public function students(Request $request): View
    {
        $teacher = $request->user();
        $classIds = $this->classIds($teacher);
        $students = User::with(['classroom', 'grades.subject'])
            ->whereIn('classroom_id', $classIds)->where('role', 'student')->orderBy('name')->get();
        $risks = RiskPrediction::with('subject')->whereIn('student_id', $students->pluck('id'))->get()->groupBy('student_id');
        return view('teacher.students', compact('students', 'risks'));
    }

    public function student(Request $request, User $student): View
    {
        $teacher = $request->user();
        abort_unless(
            $student->role === 'student'
            && $student->school_id === $teacher->school_id
            && in_array($student->classroom_id, $this->classIds($teacher), true),
            403,
        );

        $grades = Grade::with(['subject', 'assessmentType'])
            ->where('student_id', $student->id)->orderBy('assessed_at')->get();
        $risk = RiskPrediction::with('subject')->where('student_id', $student->id)
            ->orderByRaw("CASE status WHEN 'at_risk' THEN 1 WHEN 'monitor' THEN 2 ELSE 3 END")->first();
        $focusSubject = $risk?->subject ?? $teacher->subject ?? $grades->first()?->subject;
        $trend = collect();
        if ($focusSubject) {
            $focusGrades = $grades->where('subject_id', $focusSubject->id)->values();
            $trend = $focusGrades->map(function (Grade $grade) use ($student, $focusSubject) {
                $classAverage = Grade::where('classroom_id', $student->classroom_id)
                    ->where('subject_id', $focusSubject->id)->where('title', $grade->title)->avg('score');
                return [
                    'label' => $grade->title,
                    'score' => (float) $grade->score,
                    'class_average' => round((float) $classAverage, 1),
                ];
            });
        }

        $subjectAverages = $grades->groupBy('subject_id')->map(function ($rows) use ($student) {
            $subject = $rows->first()->subject;
            return [
                'subject' => $subject,
                'average' => round($rows->avg('score'), 1),
                'class_average' => round((float) Grade::where('classroom_id', $student->classroom_id)
                    ->where('subject_id', $subject->id)->avg('score'), 1),
            ];
        })->sortBy('subject.name')->values();

        return view('teacher.student', compact('student', 'grades', 'risk', 'focusSubject', 'trend', 'subjectAverages'));
    }

    public function analytics(): View
    {
        $snapshot = MlModelSnapshot::with([
            'classMetrics' => fn ($query) => $query->orderBy('grade_level')->orderBy('classroom_name'),
            'featureMetrics' => fn ($query) => $query->orderBy('rank'),
        ])->latest()->firstOrFail();

        return view('teacher.analytics', compact('snapshot'));
    }

    public function exportGrades(Request $request): StreamedResponse
    {
        $teacher = $request->user();
        $rows = Grade::with(['student', 'classroom', 'subject', 'assessmentType'])->where('teacher_id', $teacher->id)->orderBy('assessed_at')->get();
        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Tanggal', 'Kelas', 'Mata Pelajaran', 'Jenis', 'Penilaian', 'Siswa', 'Nilai']);
            foreach ($rows as $grade) {
                fputcsv($out, [$grade->assessed_at->format('Y-m-d'), $grade->classroom->name, $grade->subject->name, $grade->assessmentType->name, $grade->title, $grade->student->name, $grade->score]);
            }
            fclose($out);
        }, 'nilai-tanyaguru.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function printGrades(Request $request): View
    {
        $teacher = $request->user();
        return view('teacher.print-grades', [
            'rows' => Grade::with(['student', 'classroom', 'subject', 'assessmentType'])->where('teacher_id', $teacher->id)->orderBy('classroom_id')->orderBy('student_id')->get(),
        ]);
    }

    private function classIds(User $teacher): array
    {
        $ids = DB::table('teaching_assignments')->where('teacher_id', $teacher->id)->pluck('classroom_id')->map(fn ($id) => (int) $id)->all();
        return $ids ?: Classroom::where('school_id', $teacher->school_id)->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    private function context(Request $request, User $teacher): array
    {
        $classIds = $this->classIds($teacher);
        $classroom = Classroom::whereIn('id', $classIds)->find($request->integer('classroom')) ?? Classroom::whereIn('id', $classIds)->firstOrFail();
        $subject = Subject::where('school_id', $teacher->school_id)->find($request->integer('subject')) ?? $teacher->subject ?? Subject::where('school_id', $teacher->school_id)->firstOrFail();
        return [
            'classroom' => $classroom, 'subject' => $subject,
            'classrooms' => Classroom::whereIn('id', $classIds)->orderBy('name')->get(),
            'subjects' => Subject::where('school_id', $teacher->school_id)->orderBy('name')->get(),
        ];
    }
}
