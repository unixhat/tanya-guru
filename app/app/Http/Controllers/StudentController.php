<?php

namespace App\Http\Controllers;

use App\Models\Assignment;
use App\Models\Exercise;
use App\Models\Grade;
use App\Models\Material;
use App\Models\RiskPrediction;
use App\Models\Submission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class StudentController extends Controller
{
    public function dashboard(Request $request): View
    {
        $student = $request->user();
        return view('student.dashboard', [
            'assignments' => Assignment::with('subject')->where('classroom_id', $student->classroom_id)->where('status', 'published')->where('due_at', '>=', now())->orderBy('due_at')->take(4)->get(),
            'latestGrades' => Grade::with(['subject', 'assessmentType'])->where('student_id', $student->id)->latest('assessed_at')->take(5)->get(),
            'risks' => RiskPrediction::with('subject')->where('student_id', $student->id)->whereIn('status', ['at_risk', 'monitor'])->get(),
            'exerciseCount' => Exercise::where('student_id', $student->id)->whereNull('completed_at')->count(),
        ]);
    }

    public function materials(Request $request): View
    {
        $student = $request->user();
        return view('student.materials', [
            'materials' => Material::with(['subject', 'teacher'])->where('classroom_id', $student->classroom_id)->whereNotNull('published_at')->latest('published_at')->get(),
        ]);
    }

    public function assignments(Request $request): View
    {
        $student = $request->user();
        return view('student.assignments', [
            'assignments' => Assignment::with(['subject', 'assessmentType', 'submissions' => fn ($query) => $query->where('student_id', $student->id)])
                ->where('classroom_id', $student->classroom_id)->where('status', 'published')->orderBy('due_at')->get(),
        ]);
    }

    public function submitAssignment(Request $request, Assignment $assignment): RedirectResponse
    {
        $student = $request->user();
        abort_unless($assignment->school_id === $student->school_id && $assignment->classroom_id === $student->classroom_id && $assignment->status === 'published', 403);
        $data = $request->validate(['answer' => ['required', 'string', 'max:20000']]);
        Submission::updateOrCreate(
            ['assignment_id' => $assignment->id, 'student_id' => $student->id],
            ['answer' => $data['answer'], 'submitted_at' => now(), 'score' => null, 'feedback' => null],
        );
        return back()->with('success', 'Jawaban tugas berhasil dikirim.');
    }

    public function grades(Request $request): View
    {
        $student = $request->user();
        $grades = Grade::with(['subject', 'assessmentType'])->where('student_id', $student->id)->latest('assessed_at')->get();
        $risks = RiskPrediction::with('subject')->where('student_id', $student->id)->get();
        $focusRisk = $risks->sortBy(fn ($risk) => ['at_risk' => 1, 'monitor' => 2, 'good' => 3][$risk->status])->first();
        $focusSubject = $focusRisk?->subject ?? $grades->first()?->subject;
        $trend = collect();
        if ($focusSubject) {
            $trend = $grades->where('subject_id', $focusSubject->id)->sortBy('assessed_at')->values()->map(function (Grade $grade) use ($student, $focusSubject) {
                return [
                    'label' => $grade->title,
                    'score' => (float) $grade->score,
                    'class_average' => round((float) Grade::where('classroom_id', $student->classroom_id)
                        ->where('subject_id', $focusSubject->id)->where('title', $grade->title)->avg('score'), 1),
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
        return view('student.grades', [
            'grades' => $grades,
            'averages' => $grades->groupBy('subject.name')->map(fn ($items) => round($items->avg('score'), 1)),
            'risks' => $risks,
            'focusRisk' => $focusRisk,
            'focusSubject' => $focusSubject,
            'trend' => $trend,
            'subjectAverages' => $subjectAverages,
        ]);
    }

    public function exercises(Request $request): View
    {
        return view('student.exercises', [
            'exercises' => Exercise::with('subject')->where('student_id', $request->user()->id)->latest()->get(),
        ]);
    }

    public function submitExercise(Request $request, Exercise $exercise): RedirectResponse
    {
        abort_unless($exercise->student_id === $request->user()->id, 403);
        $data = $request->validate(['answer' => ['required', 'string', 'max:2000']]);
        $expected = mb_strtolower(trim(preg_replace('/\s+/', ' ', $exercise->expected_answer)));
        $actual = mb_strtolower(trim(preg_replace('/\s+/', ' ', $data['answer'])));
        $correct = $actual === $expected || str_contains($actual, $expected);
        $exercise->update([
            'submitted_answer' => $data['answer'],
            'feedback' => $correct ? 'Benar. Langkah dan hasilmu sudah tepat.' : 'Belum tepat. Baca kembali materi terkait lalu coba lagi.',
            'completed_at' => $correct ? now() : null,
        ]);
        return back()->with($correct ? 'success' : 'warning', $exercise->feedback);
    }
}
