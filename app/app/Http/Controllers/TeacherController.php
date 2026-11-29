<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\AssessmentType;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\Material;
use App\Models\MlModelSnapshot;
use App\Models\ModelPrediction;
use App\Models\Exercise;
use App\Notifications\TanyaNotice;
use App\Services\MaterialIndexer;
use App\Services\ModelPredictionService;
use App\Services\QuestionGenerator;
use Illuminate\Support\Facades\Log;
use Throwable;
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
    public const NO_CLASS = 'Anda belum ditetapkan sebagai guru pengampu kelas mana pun. Minta admin menetapkannya di menu Data Sekolah.';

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
            ->map(fn ($rows, $title) => ['title' => $title, 'average' => round($rows->avg('score'), 1), 'first' => $rows->min('assessed_at')])
            ->sortBy('first')   // in the order the assessments were held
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
            'predictions' => ModelPrediction::with('student.classroom')->whereIn('student_id', $studentIds)->where('flagged', true)
                ->orderByDesc('probability')->get(),
            'notifications' => $teacher->unreadNotifications()->take(5)->get(),
            'noClass' => $classIds === [],
            'classNames' => Classroom::whereIn('id', $classIds)->orderBy('name')->pluck('name')->implode(', '),
        ]);
    }

    public function grades(Request $request): View|RedirectResponse
    {
        $teacher = $request->user();
        if ($this->classIds($teacher) === []) {
            return redirect()->route('teacher.dashboard')->with('warning', self::NO_CLASS);
        }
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
            'materials' => Material::with(['classroom', 'subject'])->withCount('chunks')->where('teacher_id', $teacher->id)->latest()->get(),
            'classrooms' => Classroom::whereIn('id', $this->classIds($teacher))->orderBy('name')->get(),
            'subjects' => Subject::where('school_id', $teacher->school_id)->orderBy('name')->get(),
        ]);
    }

    public function storeMaterial(Request $request, MaterialTextExtractor $extractor, MaterialIndexer $indexer): RedirectResponse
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
        $path = $name = null;
        $content = trim((string) ($data['content'] ?? ''));
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $content = trim($content."\n\n".$extractor->extract($file->getRealPath(), $file->extension()));
            $path = $file->store('materials');
            $name = $file->getClientOriginalName();
        }
        unset($data['file']);
        $material = Material::create([
            ...$data, 'school_id' => $teacher->school_id, 'teacher_id' => $teacher->id,
            'content' => $content, 'file_path' => $path, 'file_name' => $name, 'published_at' => now(),
        ]);
        $chunks = $indexer->index($material);
        return back()->with('success', "Materi diterbitkan dan diindeks menjadi {$chunks} potongan untuk Tanya AI.");
    }

    public function editMaterial(Request $request, Material $material): View
    {
        abort_unless($material->teacher_id === $request->user()->id, 403);
        return view('teacher.material-edit', [
            'material' => $material,
            'classrooms' => Classroom::whereIn('id', $this->classIds($request->user()))->orderBy('name')->get(),
            'subjects' => Subject::where('school_id', $request->user()->school_id)->orderBy('name')->get(),
        ]);
    }

    public function updateMaterial(Request $request, Material $material, MaterialTextExtractor $extractor, MaterialIndexer $indexer): RedirectResponse
    {
        $teacher = $request->user();
        abort_unless($material->teacher_id === $teacher->id, 403);
        $data = $request->validate([
            'classroom_id' => ['required', Rule::in($this->classIds($teacher))],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $teacher->school_id)],
            'title' => ['required', 'string', 'max:150'],
            'chapter' => ['nullable', 'string', 'max:100'],
            'source_label' => ['nullable', 'string', 'max:180'],
            'content' => ['required', 'string', 'max:100000'],
            'file' => ['nullable', 'file', 'mimes:pdf,docx,txt', 'max:10240'],
        ]);
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $data['content'] = trim($extractor->extract($file->getRealPath(), $file->extension()));
            $data['file_path'] = $file->store('materials');
            $data['file_name'] = $file->getClientOriginalName();
        }
        unset($data['file']);
        $material->update($data);
        $chunks = $indexer->index($material);
        return redirect()->route('teacher.materials')->with('success', "Materi diperbarui dan diindeks ulang ({$chunks} potongan).");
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
            'attachment' => ['nullable', 'file', 'mimes:pdf,docx,jpg,jpeg,png', 'max:10240'],
        ]);
        $data = $this->withAttachment($request, $data);
        $assignment = Assignment::create($data + ['school_id' => $teacher->school_id, 'teacher_id' => $teacher->id, 'status' => 'published']);
        $this->notifyClass($assignment->classroom_id, 'Tugas baru: '.$assignment->title,
            $assignment->subject->name.', tenggat '.$assignment->due_at->translatedFormat('d M Y H:i').'.', route('student.assignments', absolute: false));
        return back()->with('success', 'Tugas diterbitkan dan siswa kelas '.$assignment->classroom->name.' diberi notifikasi.');
    }

    public function editAssignment(Request $request, Assignment $assignment): View
    {
        $teacher = $request->user();
        abort_unless($assignment->teacher_id === $teacher->id, 403);
        return view('teacher.assignment-edit', [
            'assignment' => $assignment,
            'classrooms' => Classroom::whereIn('id', $this->classIds($teacher))->orderBy('name')->get(),
            'subjects' => Subject::where('school_id', $teacher->school_id)->orderBy('name')->get(),
            'assessmentTypes' => AssessmentType::where('school_id', $teacher->school_id)->orderBy('id')->get(),
        ]);
    }

    public function updateAssignment(Request $request, Assignment $assignment): RedirectResponse
    {
        $teacher = $request->user();
        abort_unless($assignment->teacher_id === $teacher->id, 403);
        $data = $request->validate([
            'classroom_id' => ['required', Rule::in($this->classIds($teacher))],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $teacher->school_id)],
            'assessment_type_id' => ['required', Rule::exists('assessment_types', 'id')->where('school_id', $teacher->school_id)],
            'title' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:10000'],
            'due_at' => ['required', 'date'],
            'status' => ['required', Rule::in(['draft', 'published', 'closed'])],
            'attachment' => ['nullable', 'file', 'mimes:pdf,docx,jpg,jpeg,png', 'max:10240'],
        ]);
        $assignment->update($this->withAttachment($request, $data));
        return redirect()->route('teacher.assignments')->with('success', 'Tugas diperbarui.');
    }

    public function questions(Request $request): View
    {
        $teacher = $request->user();
        return view('teacher.questions', [
            'materials' => Material::with(['classroom', 'subject'])->withCount('chunks')->where('teacher_id', $teacher->id)->latest()->get(),
            'assessmentTypes' => AssessmentType::where('school_id', $teacher->school_id)->orderBy('id')->get(),
            'draft' => session('draft'),
        ]);
    }

    public function generateQuestions(Request $request, QuestionGenerator $generator): RedirectResponse
    {
        $data = $request->validate([
            'material_id' => ['required', Rule::exists('materials', 'id')->where('teacher_id', $request->user()->id)],
            'count' => ['required', 'integer', 'between:1,5'],
        ]);
        $material = Material::findOrFail($data['material_id']);
        $draft = $generator->draft($material, (int) $data['count']);
        if ($draft['questions'] === []) {
            return back()->withErrors(['material_id' => 'Materi ini terlalu pendek untuk dibuatkan soal.']);
        }
        return redirect()->route('teacher.questions')->with('draft', $draft + ['material_id' => $material->id])
            ->with('success', $draft['provider'] === 'gemini'
                ? 'Draf soal disusun Gemini dari materi. Periksa dan ubah bila perlu sebelum dikirim.'
                : 'Gemini tidak tersedia; draf soal isian disusun dari kalimat materi. Periksa sebelum dikirim.');
    }

    public function sendQuestions(Request $request): RedirectResponse
    {
        $teacher = $request->user();
        $data = $request->validate([
            'material_id' => ['required', Rule::exists('materials', 'id')->where('teacher_id', $teacher->id)],
            'items' => ['required', 'array', 'min:1', 'max:5'],
            'items.*.question' => ['required', 'string', 'max:500'],
            'items.*.answer' => ['required', 'string', 'max:120'],
            'mode' => ['required', Rule::in(['latihan', 'tugas'])],
            'target' => ['required_if:mode,latihan', Rule::in(['all', 'risk'])],
            'assessment_type_id' => ['required_if:mode,tugas', 'nullable', Rule::exists('assessment_types', 'id')->where('school_id', $teacher->school_id)],
            'due_at' => ['required_if:mode,tugas', 'nullable', 'date', 'after:now'],
        ]);
        $material = Material::with(['classroom', 'subject'])->findOrFail($data['material_id']);
        $items = collect($data['items'])->values();

        if ($data['mode'] === 'tugas') {
            $assignment = Assignment::create([
                'school_id' => $teacher->school_id, 'teacher_id' => $teacher->id, 'classroom_id' => $material->classroom_id,
                'subject_id' => $material->subject_id, 'assessment_type_id' => $data['assessment_type_id'],
                'title' => 'Soal '.$material->title, 'due_at' => $data['due_at'], 'status' => 'published',
                'description' => $items->map(fn ($item, $i) => ($i + 1).'. '.$item['question'])->implode("\n"),
            ]);
            $this->notifyClass($material->classroom_id, 'Tugas baru: '.$assignment->title, $material->subject->name.', tenggat '
                .$assignment->due_at->translatedFormat('d M Y H:i').'.', route('student.assignments', absolute: false));
            return redirect()->route('teacher.assignments')->with('success', 'Soal dikirim sebagai tugas ke kelas '.$material->classroom->name.'.');
        }

        $students = User::where('classroom_id', $material->classroom_id)->where('role', 'student')->where('active', true)->get();
        if ($data['target'] === 'risk') {
            $flagged = ModelPrediction::whereIn('student_id', $students->pluck('id'))->where('flagged', true)->pluck('student_id');
            $indicator = RiskPrediction::whereIn('student_id', $students->pluck('id'))->where('subject_id', $material->subject_id)
                ->whereIn('status', ['at_risk', 'monitor'])->pluck('student_id');
            $students = $students->whereIn('id', $flagged->merge($indicator)->unique());
        }
        foreach ($students as $student) {
            foreach ($items as $i => $item) {
                Exercise::create([
                    'school_id' => $teacher->school_id, 'student_id' => $student->id, 'subject_id' => $material->subject_id,
                    'material_id' => $material->id, 'source' => 'ai-guru', 'title' => 'Latihan '.$material->title.' '.($i + 1),
                    'question' => $item['question'], 'expected_answer' => $item['answer'],
                ]);
            }
            $student->notify(new TanyaNotice('Latihan baru: '.$material->title, $items->count().' soal latihan dari guru. Latihan tidak dinilai.',
                route('student.exercises', absolute: false)));
        }
        return redirect()->route('teacher.questions')->with('success', 'Latihan dikirim ke '.$students->count().' siswa.');
    }

    public function runPredictions(Request $request, ModelPredictionService $service): RedirectResponse
    {
        try {
            $result = $service->run($request->user()->school_id);
        } catch (Throwable $exception) {
            Log::channel('ai')->warning('Model prediction failed.', ['exception_class' => $exception::class, 'message' => mb_substr($exception->getMessage(), 0, 300)]);
            return back()->with('warning', 'API prediksi belum dapat dihubungi. Coba lagi nanti.');
        }
        return back()->with('success', "Prediksi model selesai: {$result['predicted']} siswa dihitung, {$result['flagged']} ditandai berisiko, "
            ."{$result['skipped']} dilewati karena nilainya belum cukup.");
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
        $risks = RiskPrediction::with('subject')->whereIn('student_id', $students->pluck('id'))->get()->groupBy('student_id')
            ->map(fn ($rows) => $this->focusRisk($rows, $teacher->subject_id));
        $predictions = ModelPrediction::whereIn('student_id', $students->pluck('id'))->get()->keyBy('student_id');
        return view('teacher.students', compact('students', 'risks', 'predictions'));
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
        $risk = $this->focusRisk(RiskPrediction::with('subject')->where('student_id', $student->id)->get(), $teacher->subject_id);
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

        $prediction = ModelPrediction::where('student_id', $student->id)->first();
        return view('teacher.student', compact('student', 'grades', 'risk', 'focusSubject', 'trend', 'subjectAverages', 'prediction'));
    }

    /**
     * The one risk row a teacher sees for a student, on the list and on the detail page alike: worst status first, then the
     * teacher's own subject, then subject name. Without the tie-break the two pages picked different subjects (29 Nov 2026).
     */
    private function focusRisk(\Illuminate\Support\Collection $risks, ?int $teacherSubjectId): ?RiskPrediction
    {
        $rank = ['at_risk' => 1, 'monitor' => 2, 'good' => 3];
        return $risks->sortBy([
            fn ($a, $b) => ($rank[$a->status] ?? 4) <=> ($rank[$b->status] ?? 4),
            fn ($a, $b) => ($a->subject_id !== $teacherSubjectId) <=> ($b->subject_id !== $teacherSubjectId),
            fn ($a, $b) => strcmp((string) $a->subject?->name, (string) $b->subject?->name),
        ])->first();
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

    private function withAttachment(Request $request, array $data): array
    {
        unset($data['attachment']);
        if ($request->hasFile('attachment')) {
            $data['attachment_path'] = $request->file('attachment')->store('attachments');
            $data['attachment_name'] = $request->file('attachment')->getClientOriginalName();
        }
        return $data;
    }

    private function notifyClass(int $classroomId, string $title, string $body, string $url): void
    {
        User::where('classroom_id', $classroomId)->where('role', 'student')->where('active', true)->get()
            ->each(fn (User $student) => $student->notify(new TanyaNotice($title, $body, $url)));
    }

    private function classIds(User $teacher): array
    {
        // Only the classes the admin assigned to this teacher; a teacher without an assignment sees no class (NF-03).
        return DB::table('teaching_assignments')->join('classrooms', 'classrooms.id', '=', 'teaching_assignments.classroom_id')
            ->where('teaching_assignments.teacher_id', $teacher->id)->where('classrooms.school_id', $teacher->school_id)
            ->distinct()->pluck('teaching_assignments.classroom_id')->map(fn ($id) => (int) $id)->all();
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
