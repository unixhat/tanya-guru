<?php

namespace App\Http\Controllers;

use App\Models\AssessmentType;
use App\Models\Classroom;
use App\Models\Subject;
use App\Models\User;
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
        $user->delete();
        return back()->with('success', 'Akun berhasil dihapus.');
    }

    public function settings(Request $request): View
    {
        $schoolId = $request->user()->school_id;
        return view('admin.settings', [
            'classrooms' => Classroom::where('school_id', $schoolId)->orderBy('name')->get(),
            'subjects' => Subject::where('school_id', $schoolId)->orderBy('name')->get(),
            'assessmentTypes' => AssessmentType::where('school_id', $schoolId)->orderBy('id')->get(),
        ]);
    }

    public function storeClassroom(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:40'], 'grade_level' => ['required', 'integer', 'between:1,12']]);
        Classroom::create($data + ['school_id' => $request->user()->school_id]);
        return back()->with('success', 'Kelas berhasil ditambahkan.');
    }

    public function storeSubject(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80'], 'code' => ['required', 'alpha_num', 'max:12']]);
        Subject::create($data + ['school_id' => $request->user()->school_id]);
        return back()->with('success', 'Mata pelajaran berhasil ditambahkan.');
    }

    public function storeAssessmentType(Request $request): RedirectResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:60'], 'weight' => ['required', 'numeric', 'between:0,100']]);
        AssessmentType::create($data + ['school_id' => $request->user()->school_id]);
        return back()->with('success', 'Jenis penilaian berhasil ditambahkan.');
    }
}
