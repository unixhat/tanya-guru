<?php

namespace Tests\Feature;

use App\Models\AssessmentType;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Material;
use App\Models\MlModelSnapshot;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TanyaGuruTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_login_redirects_each_role_to_its_dashboard(): void
    {
        foreach ([
            ['admin', 'admin.dashboard'],
            ['guru.matematika', 'teacher.dashboard'],
            ['rizki', 'student.dashboard'],
        ] as [$username, $route]) {
            $response = $this->post('/login', ['username' => $username, 'password' => 'LocalDemo!2026']);
            $response->assertRedirect(route('dashboard'));
            $this->get(route('dashboard'))->assertRedirect(route($route));
            $this->post(route('logout'));
        }
    }

    public function test_role_boundaries_are_enforced(): void
    {
        $student = User::where('username', 'rizki')->firstOrFail();
        $this->actingAs($student)->get(route('teacher.grades'))->assertForbidden();
        $this->actingAs($student)->get(route('student.grades'))->assertOk();
    }

    public function test_teacher_can_open_anonymized_model_analytics(): void
    {
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();

        $this->actingAs($teacher)->get(route('teacher.analytics'))
            ->assertOk()
            ->assertSee('Analitik Model Early Warning')
            ->assertSee('1.080')
            ->assertSee('74,6%')
            ->assertSee('Nama, NIS, dan NISN siswa tidak disimpan');

        $this->assertDatabaseHas('ml_model_snapshots', [
            'model_name' => 'SVC (RBF)',
            'test_students' => 224,
            'quota_flagged_students' => 56,
        ]);
        $this->assertSame(7, MlModelSnapshot::firstOrFail()->classMetrics()->count());
    }

    public function test_teacher_can_open_student_analysis_but_student_cannot(): void
    {
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $student = User::where('username', 'rizki')->firstOrFail();

        $this->actingAs($teacher)->get(route('teacher.students.show', $student))
            ->assertOk()
            ->assertSee('Perkembangan nilai Matematika')
            ->assertSee('Nilai semua mata pelajaran');

        $this->actingAs($student)->get(route('teacher.students.show', $student))->assertForbidden();
    }

    public function test_student_grades_page_contains_live_analysis(): void
    {
        $student = User::where('username', 'rizki')->firstOrFail();

        $this->actingAs($student)->get(route('student.grades'))
            ->assertOk()
            ->assertSee('Perkembangan nilai Matematika')
            ->assertSee('Perbandingan mata pelajaran')
            ->assertSee('Saran belajar');
    }

    public function test_student_can_open_published_materials(): void
    {
        $student = User::where('username', 'rizki')->firstOrFail();

        $this->actingAs($student)->get(route('student.materials'))
            ->assertOk()
            ->assertSee('Persamaan Linear Satu Variabel')
            ->assertSee('Sistem Pencernaan Manusia');
    }

    public function test_teacher_can_open_materials_and_assignments(): void
    {
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();

        $this->actingAs($teacher)->get(route('teacher.materials'))
            ->assertOk()
            ->assertSee('Persamaan Linear Satu Variabel');

        $this->actingAs($teacher)->get(route('teacher.assignments'))
            ->assertOk()
            ->assertSee('PR Persamaan Linear');
    }

    public function test_teacher_can_store_valid_grades_but_not_out_of_range_scores(): void
    {
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $student = User::where('username', 'rizki')->firstOrFail();
        $classroom = Classroom::firstOrFail();
        $subject = Subject::where('code', 'MTK')->firstOrFail();
        $type = AssessmentType::where('name', 'Harian')->firstOrFail();

        $payload = [
            'classroom_id' => $classroom->id, 'subject_id' => $subject->id, 'assessment_type_id' => $type->id,
            'title' => 'Harian Test', 'assessed_at' => now()->format('Y-m-d'), 'scores' => [$student->id => 81],
        ];
        $this->actingAs($teacher)->post(route('teacher.grades.store'), $payload)->assertSessionHas('success');
        $this->assertDatabaseHas('grades', ['student_id' => $student->id, 'title' => 'Harian Test', 'score' => 81]);

        $payload['scores'][$student->id] = 120;
        $this->actingAs($teacher)->post(route('teacher.grades.store'), $payload)->assertSessionHasErrors('scores.'.$student->id);
    }

    public function test_student_can_submit_only_an_assignment_for_their_class(): void
    {
        $student = User::where('username', 'rizki')->firstOrFail();
        $assignment = Assignment::firstOrFail();
        $this->actingAs($student)->post(route('student.assignments.submit', $assignment), ['answer' => '2x = 12 sehingga x = 6'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('submissions', ['student_id' => $student->id, 'assignment_id' => $assignment->id]);
    }

    public function test_grounded_answer_cites_a_matching_school_material(): void
    {
        $student = User::where('username', 'rizki')->firstOrFail();
        $subject = Subject::where('code', 'MTK')->firstOrFail();
        $this->actingAs($student)->post(route('ai.ask'), ['subject_id' => $subject->id, 'question' => 'Bagaimana menyelesaikan persamaan 3x + 5 = 20?'])
            ->assertSessionHas('success');
        $this->assertDatabaseHas('ai_messages', ['user_id' => $student->id, 'subject_id' => $subject->id]);
        $this->assertDatabaseMissing('ai_messages', ['user_id' => $student->id, 'material_id' => null]);
    }

    public function test_ai_uses_matching_subject_when_selected_subject_is_wrong(): void
    {
        config([
            'services.gemini.key' => null,
            'services.gemini.relay_url' => null,
            'services.gemini.relay_token' => null,
        ]);
        $student = User::where('username', 'rizki')->firstOrFail();
        $selectedSubject = Subject::where('code', 'BIN')->firstOrFail();
        $matchedSubject = Subject::where('code', 'MTK')->firstOrFail();
        $material = Material::where('subject_id', $matchedSubject->id)->firstOrFail();

        $this->actingAs($student)->post(route('ai.ask'), [
            'subject_id' => $selectedSubject->id,
            'question' => 'Persamaan linear itu apa?',
        ])->assertSessionHas('success');

        $this->assertDatabaseHas('ai_messages', [
            'user_id' => $student->id,
            'subject_id' => $matchedSubject->id,
            'material_id' => $material->id,
            'question' => 'Persamaan linear itu apa?',
        ]);
    }

    public function test_grounded_answer_uses_gemini_when_configured(): void
    {
        config([
            'services.gemini.key' => 'test-gemini-key',
            'services.gemini.model' => 'gemini-3.5-flash-lite',
            'services.gemini.relay_url' => null,
            'services.gemini.relay_token' => null,
        ]);
        Http::fake([
            'generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Kurangi kedua ruas dengan 5, lalu bagi dengan 3 sehingga x = 5.']]],
                ]],
            ]),
        ]);
        $student = User::where('username', 'rizki')->firstOrFail();
        $subject = Subject::where('code', 'MTK')->firstOrFail();

        $this->actingAs($student)->post(route('ai.ask'), [
            'subject_id' => $subject->id,
            'question' => 'Bagaimana menyelesaikan persamaan 3x + 5 = 20?',
        ])->assertSessionHas('success', 'Jawaban dibuat oleh Gemini dari materi sekolah.');

        $this->assertDatabaseHas('ai_messages', [
            'user_id' => $student->id,
            'answer' => 'Kurangi kedua ruas dengan 5, lalu bagi dengan 3 sehingga x = 5.',
        ]);
        Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'gemini-3.5-flash-lite:generateContent')
            && $request->hasHeader('x-goog-api-key', 'test-gemini-key')
            && str_contains((string) data_get($request->data(), 'contents.0.parts.0.text'), 'Modul Matematika Kelas VIII'));
    }

    public function test_grounded_answer_prefers_authenticated_relay(): void
    {
        config([
            'services.gemini.key' => null,
            'services.gemini.model' => 'gemini-3.5-flash-lite',
            'services.gemini.relay_url' => 'https://relay.example.test/generate',
            'services.gemini.relay_token' => 'test-relay-token',
        ]);
        Http::fake([
            'relay.example.test/*' => Http::response([
                'candidates' => [[
                    'content' => ['parts' => [['text' => 'Jawaban aman dari relay Gemini.']]],
                ]],
            ]),
        ]);
        $student = User::where('username', 'rizki')->firstOrFail();
        $subject = Subject::where('code', 'MTK')->firstOrFail();

        $this->actingAs($student)->post(route('ai.ask'), [
            'subject_id' => $subject->id,
            'question' => 'Bagaimana menyelesaikan persamaan linear?',
        ])->assertSessionHas('success', 'Jawaban dibuat oleh Gemini dari materi sekolah.');

        $this->assertDatabaseHas('ai_messages', [
            'user_id' => $student->id,
            'answer' => 'Jawaban aman dari relay Gemini.',
        ]);
        Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://relay.example.test/generate'
            && $request->hasHeader('Authorization', 'Bearer test-relay-token')
            && ! $request->hasHeader('x-goog-api-key'));
    }
}
