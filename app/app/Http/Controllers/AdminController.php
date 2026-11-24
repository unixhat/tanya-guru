<?php

namespace App\Http\Controllers;

use App\Models\AssessmentType;
use App\Models\Classroom;
use App\Models\Subject;
use App\Models\User;
use App\Services\GradeReportService;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AdminController extends Controller
{
    public function dashboard(Request $request): View
    {
        $schoolId = $request->user()->school_id;
        return view('admin.dashboard', [
            'counts' => [
                'students' => User::where('school_id', $schoolId)->where('role', 'student')->count(),
                'teachers' => User::where('school_id', $schoolId)->where('role', 'teacher')->count(),
                'classrooms' => Classroom::where('school_id', $schoolId)->count(),
                'subjects' => Subject::where('school_id', $schoolId)->count(),
            ],
            'recentUsers' => User::where('school_id', $schoolId)->latest()->take(6)->get(),
        ]);
    }

    public function users(Request $request): View
    {
        $schoolId = $request->user()->school_id;
        return view('admin.users', [
            'users' => User::with(['classroom', 'subject'])->where('school_id', $schoolId)->orderBy('role')->orderBy('name')->get(),
            'classrooms' => Classroom::where('school_id', $schoolId)->orderBy('name')->get(),
            'subjects' => Subject::where('school_id', $schoolId)->orderBy('name')->get(),
        ]);
    }

    public function storeUser(Request $request): RedirectResponse
    {
        $schoolId = $request->user()->school_id;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'username' => ['required', 'alpha_dash', 'max:80', 'unique:users,username'],
            'email' => ['required', 'email', 'max:160', 'unique:users,email'],
            'password' => ['required', 'string', 'min:10'],
            'role' => ['required', Rule::in(['admin', 'teacher', 'student'])],
            'classroom_id' => ['nullable', Rule::exists('classrooms', 'id')->where('school_id', $schoolId)],
            'subject_id' => ['nullable', Rule::exists('subjects', 'id')->where('school_id', $schoolId)],
        ]);
        $data['school_id'] = $schoolId;
        User::create($data);

        return back()->with('success', 'Akun berhasil dibuat.');
    }

    public function destroyUser(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->school_id === $request->user()->school_id && $user->id !== $request->user()->id, 403);
        // Grades, materials and assignments are deleted with their user (foreign keys cascade), so an account that
        // already holds learning data is deactivated instead of deleted.
        if ($this->usage(['grades' => ['teacher_id', 'student_id'], 'materials' => ['teacher_id'],
            'assignments' => ['teacher_id'], 'submissions' => ['student_id']], $user->id) > 0) {
            return back()->with('warning', 'Akun '.$user->name.' sudah memiliki data nilai, materi, atau tugas. '
                .'Nonaktifkan akun melalui tombol Ubah agar data tersebut tidak ikut terhapus.');
        }
        $user->delete();
        return back()->with('success', 'Akun berhasil dihapus.');
    }

    /** Number of rows that reference the given id in any of the listed table columns. */
    private function usage(array $columns, int $id): int
    {
        $total = 0;
        foreach ($columns as $table => $fields) {
            $total += DB::table($table)->where(function ($query) use ($fields, $id) {
                foreach ($fields as $field) {
                    $query->orWhere($field, $id);
                }
            })->count();
        }
        return $total;
    }

    public function editUser(Request $request, User $user): View
    {
        $schoolId = $request->user()->school_id;
        abort_unless($user->school_id === $schoolId, 403);
        return view('admin.user-edit', [
            'user' => $user,
            'classrooms' => Classroom::where('school_id', $schoolId)->orderBy('name')->get(),
            'subjects' => Subject::where('school_id', $schoolId)->orderBy('name')->get(),
        ]);
    }

    public function updateUser(Request $request, User $user): RedirectResponse
    {
        $schoolId = $request->user()->school_id;
        abort_unless($user->school_id === $schoolId, 403);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'email', 'max:160', Rule::unique('users', 'email')->ignore($user->id)],
            'role' => ['required', Rule::in(['admin', 'teacher', 'student'])],
            'classroom_id' => ['nullable', Rule::exists('classrooms', 'id')->where('school_id', $schoolId)],
            'subject_id' => ['nullable', Rule::exists('subjects', 'id')->where('school_id', $schoolId)],
            'active' => ['required', 'boolean'],
            'password' => ['nullable', 'string', 'min:10'],
        ]);
        abort_if($user->id === $request->user()->id && (! $data['active'] || $data['role'] !== 'admin'), 422, 'Admin tidak dapat menonaktifkan akunnya sendiri.');
        if (blank($data['password'])) {
            unset($data['password']);
        }
        $user->update($data);
        return redirect()->route('admin.users')->with('success', 'Akun '.$user->name.' diperbarui.');
    }

    public function settings(Request $request): View
    {
        $schoolId = $request->user()->school_id;
        return view('admin.settings', [
            'classrooms' => Classroom::where('school_id', $schoolId)->orderBy('name')->get(),
            'subjects' => Subject::where('school_id', $schoolId)->orderBy('name')->get(),
            'assessmentTypes' => AssessmentType::where('school_id', $schoolId)->orderBy('id')->get(),
            'teachers' => User::where('school_id', $schoolId)->where('role', 'teacher')->orderBy('name')->get(),
            'teaching' => DB::table('teaching_assignments')
                ->join('users', 'users.id', '=', 'teaching_assignments.teacher_id')
                ->join('classrooms', 'classrooms.id', '=', 'teaching_assignments.classroom_id')
                ->join('subjects', 'subjects.id', '=', 'teaching_assignments.subject_id')
                ->where('users.school_id', $schoolId)
                ->orderBy('classrooms.name')->orderBy('subjects.name')
                ->get(['teaching_assignments.id', 'users.name as teacher', 'classrooms.name as classroom', 'subjects.name as subject']),
        ]);
    }

    public function storeTeaching(Request $request): RedirectResponse
    {
        $schoolId = $request->user()->school_id;
        $data = $request->validate([
            'teacher_id' => ['required', Rule::exists('users', 'id')->where('school_id', $schoolId)->where('role', 'teacher')],
            'classroom_id' => ['required', Rule::exists('classrooms', 'id')->where('school_id', $schoolId)],
            'subject_id' => ['required', Rule::exists('subjects', 'id')->where('school_id', $schoolId)],
        ]);
        DB::table('teaching_assignments')->updateOrInsert($data, ['created_at' => now(), 'updated_at' => now()]);
        return back()->with('success', 'Guru pengampu disimpan.');
    }

    public function destroyTeaching(Request $request, int $id): RedirectResponse
    {
        $row = DB::table('teaching_assignments')->join('users', 'users.id', '=', 'teaching_assignments.teacher_id')
            ->where('teaching_assignments.id', $id)->first(['users.school_id']);
        abort_unless($row && $row->school_id === $request->user()->school_id, 403);
        DB::table('teaching_assignments')->where('id', $id)->delete();
        return back()->with('success', 'Guru pengampu dihapus.');
    }

    public function reports(Request $request, GradeReportService $reports): View
    {
        $schoolId = $request->user()->school_id;
        $classrooms = Classroom::where('school_id', $schoolId)->orderBy('name')->get();
        $classroom = $classrooms->firstWhere('id', $request->integer('classroom')) ?? $classrooms->first();
        return view('admin.reports', ['classrooms' => $classrooms, 'report' => $classroom ? $reports->build($classroom) : null]);
    }

    public function reportExcel(Request $request, Classroom $classroom, GradeReportService $reports): Response
    {
        abort_unless($classroom->school_id === $request->user()->school_id, 403);
        return response()->download($reports->xlsx($classroom), 'laporan-nilai-'.$classroom->name.'.xlsx', [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ])->deleteFileAfterSend();
    }

    public function reportPdf(Request $request, Classroom $classroom, GradeReportService $reports): Response
    {
        abort_unless($classroom->school_id === $request->user()->school_id, 403);
        return response($reports->pdf($classroom), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="laporan-nilai-'.$classroom->name.'.pdf"',
        ]);
    }

    public function storeClassroom(Request $request): RedirectResponse
    {
        $data = $request->validate($this->classroomRules());
        Classroom::create($data + ['school_id' => $request->user()->school_id]);
        return back()->with('success', 'Kelas berhasil ditambahkan.');
    }

    public function updateClassroom(Request $request, Classroom $classroom): RedirectResponse
    {
        abort_unless($classroom->school_id === $request->user()->school_id, 403);
        $classroom->update($request->validate($this->classroomRules()));
        return back()->with('success', 'Kelas '.$classroom->name.' diperbarui.');
    }

    public function destroyClassroom(Request $request, Classroom $classroom): RedirectResponse
    {
        abort_unless($classroom->school_id === $request->user()->school_id, 403);
        if ($this->usage(['users' => ['classroom_id'], 'materials' => ['classroom_id'], 'assignments' => ['classroom_id'],
            'grades' => ['classroom_id']], $classroom->id) > 0) {
            return back()->with('warning', 'Kelas '.$classroom->name.' masih memiliki siswa, materi, tugas, atau nilai, sehingga tidak dapat dihapus.');
        }
        $classroom->delete();
        return back()->with('success', 'Kelas dihapus.');
    }

    public function storeSubject(Request $request): RedirectResponse
    {
        $schoolId = $request->user()->school_id;
        $data = $request->validate($this->subjectRules($schoolId));
        Subject::create($data + ['school_id' => $schoolId]);
        return back()->with('success', 'Mata pelajaran berhasil ditambahkan.');
    }

    public function updateSubject(Request $request, Subject $subject): RedirectResponse
    {
        abort_unless($subject->school_id === $request->user()->school_id, 403);
        $subject->update($request->validate($this->subjectRules($subject->school_id, $subject->id)));
        return back()->with('success', 'Mata pelajaran '.$subject->name.' diperbarui.');
    }

    public function destroySubject(Request $request, Subject $subject): RedirectResponse
    {
        abort_unless($subject->school_id === $request->user()->school_id, 403);
        if ($this->usage(['materials' => ['subject_id'], 'assignments' => ['subject_id'], 'grades' => ['subject_id'],
            'exercises' => ['subject_id'], 'ai_messages' => ['subject_id']], $subject->id) > 0) {
            return back()->with('warning', 'Mata pelajaran '.$subject->name.' sudah dipakai materi, tugas, nilai, atau latihan, sehingga tidak dapat dihapus.');
        }
        $subject->delete();
        return back()->with('success', 'Mata pelajaran dihapus.');
    }

    public function storeAssessmentType(Request $request): RedirectResponse
    {
        $data = $request->validate($this->assessmentTypeRules());
        AssessmentType::create($data + ['school_id' => $request->user()->school_id]);
        return back()->with('success', 'Jenis penilaian berhasil ditambahkan.');
    }

    public function updateAssessmentType(Request $request, AssessmentType $assessmentType): RedirectResponse
    {
        abort_unless($assessmentType->school_id === $request->user()->school_id, 403);
        $assessmentType->update($request->validate($this->assessmentTypeRules()));
        return back()->with('success', 'Jenis penilaian '.$assessmentType->name.' diperbarui.');
    }

    public function destroyAssessmentType(Request $request, AssessmentType $assessmentType): RedirectResponse
    {
        abort_unless($assessmentType->school_id === $request->user()->school_id, 403);
        if ($this->usage(['assignments' => ['assessment_type_id'], 'grades' => ['assessment_type_id']], $assessmentType->id) > 0) {
            return back()->with('warning', 'Jenis penilaian '.$assessmentType->name.' sudah dipakai tugas atau nilai, sehingga tidak dapat dihapus.');
        }
        $assessmentType->delete();
        return back()->with('success', 'Jenis penilaian dihapus.');
    }

    private function classroomRules(): array
    {
        return ['name' => ['required', 'string', 'max:40'], 'grade_level' => ['required', 'integer', 'between:1,12']];
    }

    private function subjectRules(int $schoolId, ?int $ignoreId = null): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'code' => ['required', 'alpha_num', 'max:12', Rule::unique('subjects', 'code')->where('school_id', $schoolId)->ignore($ignoreId)],
        ];
    }

    private function assessmentTypeRules(): array
    {
        return ['name' => ['required', 'string', 'max:60'], 'weight' => ['required', 'numeric', 'between:0,100']];
    }
}
