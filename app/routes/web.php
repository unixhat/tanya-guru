<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AiController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FileController;
use App\Http\Controllers\NotificationController;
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
        Route::get('/users/{user}/edit', [AdminController::class, 'editUser'])->name('users.edit');
        Route::put('/users/{user}', [AdminController::class, 'updateUser'])->name('users.update');
        Route::post('/teaching', [AdminController::class, 'storeTeaching'])->name('teaching.store');
        Route::delete('/teaching/{id}', [AdminController::class, 'destroyTeaching'])->whereNumber('id')->name('teaching.destroy');
        Route::get('/reports', [AdminController::class, 'reports'])->name('reports');
        Route::get('/reports/{classroom}/excel', [AdminController::class, 'reportExcel'])->name('reports.excel');
        Route::get('/reports/{classroom}/pdf', [AdminController::class, 'reportPdf'])->name('reports.pdf');
        Route::get('/settings', [AdminController::class, 'settings'])->name('settings');
        Route::post('/classrooms', [AdminController::class, 'storeClassroom'])->name('classrooms.store');
        Route::put('/classrooms/{classroom}', [AdminController::class, 'updateClassroom'])->name('classrooms.update');
        Route::delete('/classrooms/{classroom}', [AdminController::class, 'destroyClassroom'])->name('classrooms.destroy');
        Route::post('/subjects', [AdminController::class, 'storeSubject'])->name('subjects.store');
        Route::put('/subjects/{subject}', [AdminController::class, 'updateSubject'])->name('subjects.update');
        Route::delete('/subjects/{subject}', [AdminController::class, 'destroySubject'])->name('subjects.destroy');
        Route::post('/assessment-types', [AdminController::class, 'storeAssessmentType'])->name('assessment-types.store');
        Route::put('/assessment-types/{assessmentType}', [AdminController::class, 'updateAssessmentType'])->name('assessment-types.update');
        Route::delete('/assessment-types/{assessmentType}', [AdminController::class, 'destroyAssessmentType'])->name('assessment-types.destroy');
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
        Route::get('/materials/{material}/edit', [TeacherController::class, 'editMaterial'])->name('materials.edit');
        Route::put('/materials/{material}', [TeacherController::class, 'updateMaterial'])->name('materials.update');
        Route::get('/assignments', [TeacherController::class, 'assignments'])->name('assignments');
        Route::post('/assignments', [TeacherController::class, 'storeAssignment'])->name('assignments.store');
        Route::delete('/assignments/{assignment}', [TeacherController::class, 'destroyAssignment'])->name('assignments.destroy');
        Route::get('/assignments/{assignment}/edit', [TeacherController::class, 'editAssignment'])->name('assignments.edit');
        Route::put('/assignments/{assignment}', [TeacherController::class, 'updateAssignment'])->name('assignments.update');
        Route::get('/questions', [TeacherController::class, 'questions'])->name('questions');
        // Each AI route counts on its own (third throttle argument): with one shared per-user counter, six questions to
        // Tanya AI used up the five-per-minute limit of the exercise generator (HTTP 429).
        Route::post('/questions/generate', [TeacherController::class, 'generateQuestions'])->middleware('throttle:10,1,questions')->name('questions.generate');
        Route::post('/questions/send', [TeacherController::class, 'sendQuestions'])->name('questions.send');
        Route::post('/predictions/run', [TeacherController::class, 'runPredictions'])->middleware('throttle:4,1,predictions')->name('predictions.run');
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
        Route::post('/exercises-generate', [StudentController::class, 'generateExercises'])->middleware('throttle:5,1,exercises')->name('exercises.generate');
    });

    Route::middleware('role:teacher,student')->group(function () {
        Route::get('/ai', [AiController::class, 'index'])->name('ai.index');
        Route::post('/ai', [AiController::class, 'ask'])->middleware('throttle:20,1,ai')->name('ai.ask');
        Route::get('/files/materials/{material}', [FileController::class, 'material'])->name('files.material');
        Route::get('/files/assignments/{assignment}', [FileController::class, 'attachment'])->name('files.attachment');
    });

    Route::get('/notifications/{id}', [NotificationController::class, 'read'])->name('notifications.read');
    Route::post('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
});
