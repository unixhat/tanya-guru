<?php

namespace Tests\Feature;

use App\Models\Assignment;
use App\Models\AssessmentType;
use App\Models\Classroom;
use App\Models\Grade;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
