<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\StudentController;
use App\Http\Controllers\TeacherController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/login');
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:6,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');

    Route::middleware('role:admin')->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', [AdminController::class, 'dashboard'])->name('dashboard');
        Route::get('/users', [AdminController::class, 'users'])->name('users');
        Route::post('/users', [AdminController::class, 'storeUser'])->name('users.store');
        Route::delete('/users/{user}', [AdminController::class, 'destroyUser'])->name('users.destroy');
        Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
        Route::post('/classrooms', [AdminController::class, 'storeClassroom'])->name('classrooms.store');
        Route::post('/subjects', [AdminController::class, 'storeSubject'])->name('subjects.store');
        Route::post('/assessment-types', [AdminController::class, 'storeAssessmentType'])->name('assessment-types.store');
    });

    Route::middleware('role:teacher')->prefix('teacher')->name('teacher.')->group(function () {
        Route::get('/', [TeacherController::class, 'dashboard'])->name('dashboard');
        Route::get('/grades', [TeacherController::class, 'grades'])->name('grades');
        Route::post('/grades', [TeacherController::class, 'storeGrades'])->name('grades.store');
        Route::get('/grades/export', [TeacherController::class, 'exportGrades'])->name('grades.export');
        Route::get('/grades/print', [TeacherController::class, 'printGrades'])->name('grades.print');
        Route::get('/materials', [TeacherController::class, 'materials'])->name('materials');
        Route::post('/materials', [TeacherController::class, 'storeMaterial'])->name('materials.store');
        Route::delete('/materials/{material}', [TeacherController::class, 'destroyMaterial'])->name('materials.destroy');
        Route::get('/assignments', [TeacherController::class, 'assignments'])->name('assignments');
        Route::post('/assignments', [TeacherController::class, 'storeAssignment'])->name('assignments.store');
        Route::delete('/assignments/{assignment}', [TeacherController::class, 'destroyAssignment'])->name('assignments.destroy');
        Route::post('/submissions/{submission}/grade', [TeacherController::class, 'gradeSubmission'])->name('submissions.grade');
        Route::get('/students', [TeacherController::class, 'students'])->name('students');
        Route::get('/students/{student}', [TeacherController::class, 'student'])->name('students.show');
        Route::get('/model-analytics', [TeacherController::class, 'analytics'])->name('analytics');
    });

    Route::middleware('role:student')->prefix('student')->name('student.')->group(function () {
        Route::get('/', [StudentController::class, 'dashboard'])->name('dashboard');
        Route::get('/materials', [StudentController::class, 'materials'])->name('materials');
        Route::get('/assignments', [StudentController::class, 'assignments'])->name('assignments');
        Route::post('/assignments/{assignment}/submit', [StudentController::class, 'submitAssignment'])->name('assignments.submit');
        Route::get('/grades', [StudentController::class, 'grades'])->name('grades');
        Route::get('/exercises', [StudentController::class, 'exercises'])->name('exercises');
        Route::post('/exercises/{exercise}', [StudentController::class, 'submitExercise'])->name('exercises.submit');
    });

    Route::middleware('role:teacher,student')->group(function () {
        Route::get('/ai', [AiController::class, 'index'])->name('ai.index');
        Route::post('/ai', [AiController::class, 'ask'])->middleware('throttle:20,1')->name('ai.ask');
    });
});
