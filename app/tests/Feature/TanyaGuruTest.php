<?php

namespace Tests\Feature;

use App\Models\AssessmentType;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Material;
use App\Models\Exercise;
use App\Models\MaterialChunk;
use App\Models\MlModelSnapshot;
use App\Models\ModelPrediction;
use App\Models\RiskPrediction;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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

    public function test_focus_subject_is_the_same_on_list_and_detail_and_prefers_the_teachers_subject(): void
    {
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $student = User::where('username', 'siswa4')->firstOrFail();
        $inf = Subject::where('code', 'INF')->firstOrFail();
        $mtk = Subject::where('code', 'MTK')->firstOrFail();
        RiskPrediction::where('student_id', $student->id)->delete();
        foreach ([$inf, $mtk] as $subject) {           // Informatika first: the old list code took the lowest id
            RiskPrediction::create(['school_id' => $student->school_id, 'student_id' => $student->id, 'subject_id' => $subject->id,
                'status' => 'at_risk', 'percentile' => 10, 'factors' => 'x', 'recommendation' => 'y', 'calculated_at' => now()]);
        }

        $this->actingAs($teacher)->get(route('teacher.students'))->assertOk()
            ->assertViewHas('risks', fn ($risks) => $risks->get($student->id)->subject_id === $mtk->id);
        $this->actingAs($teacher)->get(route('teacher.students.show', $student))->assertOk()
            ->assertSee('Perkembangan nilai Matematika')
            ->assertDontSee('Perkembangan nilai Informatika');
    }

    public function test_views_have_no_inline_event_handlers(): void
    {
        // The CSP has no 'unsafe-inline' for scripts, so an inline handler silently never runs (a delete without its
        // confirmation, a dead print button). Behaviour belongs in public/assets/app.js.
        foreach (\Illuminate\Support\Facades\File::allFiles(resource_path('views')) as $file) {   // no GLOB_BRACE on Alpine PHP
            $this->assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=\s*"/', $file->getContents(), $file->getPathname());
        }
        $this->assertStringContainsString('dataset?.confirm', file_get_contents(public_path('assets/app.js')));

        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $this->actingAs($teacher)->get(route('teacher.grades.print'))->assertOk()
            ->assertSee('data-print', false)->assertSee('/assets/app.js', false)->assertSee('rel="icon"', false);
        $admin = User::where('username', 'admin')->firstOrFail();
        $this->actingAs($admin)->get(route('admin.users'))->assertOk()->assertSee('data-confirm="Hapus akun ini?"', false);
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

    /** A student of the assignment's class who has not answered it yet. */
    private function unansweredStudent(Assignment $assignment): User
    {
        return User::where('role', 'student')->where('classroom_id', $assignment->classroom_id)
            ->whereDoesntHave('submissions', fn ($q) => $q->where('assignment_id', $assignment->id))->orderBy('id')->firstOrFail();
    }

    public function test_student_can_submit_only_an_assignment_for_their_class(): void
    {
        $assignment = Assignment::firstOrFail();
        $student = $this->unansweredStudent($assignment);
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

    private function noGemini(): void
    {
        config(['services.gemini.key' => null, 'services.gemini.relay_url' => null, 'services.gemini.relay_token' => null]);
    }

    public function test_materials_are_chunked_and_ranked_with_bm25(): void
    {
        $this->assertGreaterThan(0, MaterialChunk::count());
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $classroom = Classroom::firstOrFail();
        $subject = Subject::where('code', 'IPA')->firstOrFail();
        $long = str_repeat('Fotosintesis terjadi di daun dengan bantuan cahaya matahari dan klorofil. ', 15)
            .str_repeat('Respirasi sel menghasilkan energi dari glukosa di mitokondria. ', 15);
        $this->actingAs($teacher)->post(route('teacher.materials.store'), [
            'classroom_id' => $classroom->id, 'subject_id' => $subject->id, 'title' => 'Energi pada Makhluk Hidup',
            'chapter' => 'Bab 5', 'content' => $long,
        ])->assertSessionHas('success');
        $material = Material::where('title', 'Energi pada Makhluk Hidup')->firstOrFail();
        $this->assertGreaterThan(1, $material->chunks()->count());

        $this->noGemini();
        $student = User::where('username', 'rizki')->firstOrFail();
        $this->actingAs($student)->post(route('ai.ask'), ['subject_id' => $subject->id, 'question' => 'Di mana respirasi sel menghasilkan energi?'])
            ->assertSessionHas('success');
        $message = \App\Models\AiMessage::latest('id')->firstOrFail();
        $this->assertSame($material->id, $message->material_id);
        $this->assertStringContainsString('mitokondria', $message->answer);
    }

    public function test_question_not_in_material_is_not_answered(): void
    {
        $this->noGemini();
        $student = User::where('username', 'rizki')->firstOrFail();
        $subject = Subject::where('code', 'MTK')->firstOrFail();
        $this->actingAs($student)->post(route('ai.ask'), ['subject_id' => $subject->id, 'question' => 'Siapa presiden pertama Amerika?'])
            ->assertSessionHas('success', 'Jawaban belum ditemukan di materi sekolah.');
    }

    public function test_teacher_drafts_ai_questions_and_sends_them_as_exercises(): void
    {
        config(['services.gemini.key' => 'k', 'services.gemini.relay_url' => null, 'services.gemini.relay_token' => null]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [[
            'text' => "```json\n[{\"soal\": \"Tentukan x pada 2x + 4 = 10.\", \"kunci\": \"x = 3\"}, {\"soal\": \"Apa nama operasi yang sama pada kedua ruas?\", \"kunci\": \"kesetaraan\"}]\n```",
        ]]]]]])]);
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $material = Material::where('teacher_id', $teacher->id)->whereHas('subject', fn ($q) => $q->where('code', 'MTK'))->firstOrFail();

        $this->actingAs($teacher)->post(route('teacher.questions.generate'), ['material_id' => $material->id, 'count' => 2])
            ->assertRedirect(route('teacher.questions'))->assertSessionHas('draft');
        $this->actingAs($teacher)->get(route('teacher.questions'))->assertOk();

        $this->actingAs($teacher)->post(route('teacher.questions.send'), [
            'material_id' => $material->id, 'mode' => 'latihan', 'target' => 'all',
            'items' => [['question' => 'Tentukan x pada 2x + 4 = 10.', 'answer' => 'x = 3']],
        ])->assertSessionHas('success');
        $student = User::where('username', 'rizki')->firstOrFail();
        $exercise = Exercise::where('student_id', $student->id)->where('source', 'ai-guru')->firstOrFail();
        $this->assertSame(1, $student->unreadNotifications()->count());
        $this->actingAs($student)->post(route('student.exercises.submit', $exercise), ['answer' => 'x = 3'])->assertSessionHas('success');
    }

    public function test_cloze_questions_when_gemini_is_unavailable(): void
    {
        $this->noGemini();
        $student = User::where('username', 'rizki')->firstOrFail();
        $subject = Subject::where('code', 'IPA')->firstOrFail();
        $this->actingAs($student)->post(route('student.exercises.generate'), ['subject_id' => $subject->id])->assertSessionHas('success');
        $this->assertTrue(Exercise::where('student_id', $student->id)->where('source', 'ai-siswa')->where('question', 'like', 'Lengkapi kalimat%')->exists());
    }

    public function test_teacher_asks_about_class_grades_without_sending_names(): void
    {
        config(['services.gemini.key' => 'k', 'services.gemini.relay_url' => null, 'services.gemini.relay_token' => null]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [[
            'text' => 'Nilai S03 dan S04 turun pada Harian 2.',
        ]]]]]])]);
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $subject = Subject::where('code', 'MTK')->firstOrFail();
        $this->actingAs($teacher)->post(route('ai.ask'), ['subject_id' => $subject->id, 'mode' => 'nilai', 'question' => 'Siapa yang nilai hariannya turun?'])
            ->assertSessionHas('success');
        Http::assertSent(fn (HttpRequest $request) => ! str_contains(json_encode($request->data()), 'Dewi')
            && str_contains(json_encode($request->data()), 'S01'));
        $this->assertDatabaseHas('ai_messages', ['user_id' => $teacher->id, 'mode' => 'nilai',
            'answer' => 'Nilai Dewi Puspitasari dan Fajar Nugroho turun pada Harian 2.']);

        $this->noGemini();
        $this->actingAs($teacher)->post(route('ai.ask'), ['subject_id' => $subject->id, 'mode' => 'nilai', 'question' => 'Siapa yang nilainya turun?']);
        $this->assertStringContainsString('turun', \App\Models\AiMessage::latest('id')->firstOrFail()->answer);
        // students cannot use the grade mode
        $student = User::where('username', 'rizki')->firstOrFail();
        $this->actingAs($student)->post(route('ai.ask'), ['subject_id' => $subject->id, 'mode' => 'nilai', 'question' => 'Nilai kelas berapa?']);
        $this->assertDatabaseMissing('ai_messages', ['user_id' => $student->id, 'mode' => 'nilai']);
    }

    public function test_model_predictions_flag_quota_and_notify(): void
    {
        config(['services.ml.url' => 'http://ml.test']);
        Http::fake([
            'ml.test/health' => Http::response(['status' => 'ok', 'model' => 'Tuned SVC (RBF)']),
            'ml.test/predict_batch' => fn (HttpRequest $request) => Http::response(['hasil' => collect($request->data())
                ->map(fn ($item, $i) => ['urutan' => $i, 'probabilitas_berisiko' => $item['kuartil_bawah_t'] ? 0.61 : 0.08,
                    'ditandai' => $item['kuartil_bawah_t']])->all()]),
            'ml.test/predict' => Http::response(['status' => 'Berisiko', 'perlu_tinjauan_manual' => false,
                'rekomendasi' => 'Prioritas pendampingan.', 'mapel_terendah' => ['Matematika', 'B. Arab', 'B. Jawa']]),
        ]);
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $this->actingAs($teacher)->post(route('teacher.predictions.run'))->assertSessionHas('success');

        $this->assertSame(8, ModelPrediction::count());
        $this->assertSame(2, ModelPrediction::where('flagged', true)->count());
        $sent = collect(Http::recorded())->first(fn ($pair) => str_ends_with($pair[0]->url(), '/predict_batch'))[0]->data();
        $this->assertCount(13, array_filter(array_keys($sent[0]), fn ($k) => str_starts_with($k, 'mapel_')));
        $this->assertSame('B', $sent[0]['rombel']);
        $flagged = ModelPrediction::where('flagged', true)->first()->student;
        $this->assertSame(1, $flagged->unreadNotifications()->count());
        $this->assertSame(2, $teacher->unreadNotifications()->count());
        $this->actingAs($teacher)->get(route('teacher.dashboard'))->assertSee('Peringatan dini model');
        $this->actingAs($flagged)->get(route('student.dashboard'))->assertSee('Peringatan dini: perlu pendampingan');
    }

    public function test_admin_edits_users_assigns_teachers_and_downloads_reports(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $student = User::where('username', 'siswa2')->firstOrFail();
        $this->actingAs($admin)->put(route('admin.users.update', $student), [
            'name' => 'Aulia S.', 'email' => $student->email, 'role' => 'student', 'classroom_id' => $student->classroom_id,
            'subject_id' => null, 'active' => 0, 'password' => '',
        ])->assertRedirect(route('admin.users'));
        $this->assertDatabaseHas('users', ['id' => $student->id, 'name' => 'Aulia S.', 'active' => false]);

        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $classroom = Classroom::firstOrFail();
        $ipa = Subject::where('code', 'IPA')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.teaching.store'), ['teacher_id' => $teacher->id, 'classroom_id' => $classroom->id, 'subject_id' => $ipa->id])
            ->assertSessionHas('success');
        $this->assertSame(2, DB::table('teaching_assignments')->where('teacher_id', $teacher->id)->count());

        $this->actingAs($admin)->get(route('admin.reports'))->assertOk()->assertSee('Kelas 8B');
        $xlsx = $this->actingAs($admin)->get(route('admin.reports.excel', $classroom));
        $xlsx->assertOk()->assertDownload('laporan-nilai-8B.xlsx');
        $pdf = $this->actingAs($admin)->get(route('admin.reports.pdf', $classroom));
        $pdf->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $pdf->getContent());
        $this->actingAs($teacher)->get(route('admin.reports'))->assertForbidden();
    }

    public function test_material_edit_reindexes_and_download_is_scoped(): void
    {
        Storage::fake('local');
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $material = Material::where('teacher_id', $teacher->id)->firstOrFail();
        $this->actingAs($teacher)->put(route('teacher.materials.update', $material), [
            'classroom_id' => $material->classroom_id, 'subject_id' => $material->subject_id, 'title' => $material->title,
            'chapter' => $material->chapter, 'source_label' => $material->source_label, 'content' => 'Isi baru tentang gradien garis lurus.',
        ])->assertRedirect(route('teacher.materials'));
        $this->assertStringContainsString('gradien', $material->fresh()->chunks()->first()->content);

        $student = User::where('username', 'rizki')->firstOrFail();
        $this->actingAs($student)->get(route('files.material', $material))->assertOk();
        $other = User::create(['school_id' => $student->school_id, 'name' => 'Siswa Lain', 'username' => 'lain', 'email' => 'lain@x.test',
            'password' => 'LocalDemo!2026', 'role' => 'student', 'active' => true, 'classroom_id' => null]);
        $this->actingAs($other)->get(route('files.material', $material))->assertForbidden();
    }

    public function test_assignment_with_attachment_notifies_class(): void
    {
        Storage::fake('local');
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $classroom = Classroom::firstOrFail();
        $this->actingAs($teacher)->post(route('teacher.assignments.store'), [
            'classroom_id' => $classroom->id, 'subject_id' => Subject::where('code', 'MTK')->value('id'),
            'assessment_type_id' => AssessmentType::where('name', 'Tugas')->value('id'), 'title' => 'Tugas Grafik',
            'description' => 'Gambar grafik y = 2x + 1.', 'due_at' => now()->addDays(3)->format('Y-m-d H:i'),
            'attachment' => UploadedFile::fake()->create('lembar-kerja.pdf', 20, 'application/pdf'),
        ])->assertSessionHas('success');
        $assignment = Assignment::where('title', 'Tugas Grafik')->firstOrFail();
        $this->assertSame('lembar-kerja.pdf', $assignment->attachment_name);
        $student = User::where('username', 'rizki')->firstOrFail();
        $this->assertSame(1, $student->unreadNotifications()->count());
        $this->actingAs($student)->get(route('files.attachment', $assignment))->assertOk();
        $this->actingAs($teacher)->put(route('teacher.assignments.update', $assignment), [
            'classroom_id' => $classroom->id, 'subject_id' => $assignment->subject_id, 'assessment_type_id' => $assignment->assessment_type_id,
            'title' => 'Tugas Grafik Revisi', 'description' => $assignment->description, 'due_at' => $assignment->due_at->format('Y-m-d H:i'),
            'status' => 'published',
        ])->assertRedirect(route('teacher.assignments'));
        $this->assertDatabaseHas('assignments', ['id' => $assignment->id, 'title' => 'Tugas Grafik Revisi']);
    }

    public function test_relative_dates_say_pekan(): void
    {
        \Carbon\Carbon::setLocale('id');
        $this->assertStringContainsString('pekan', now()->addDays(8)->diffForHumans());
    }

    public function test_every_page_renders_for_its_role(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $student = User::where('username', 'rizki')->firstOrFail();
        $material = Material::where('teacher_id', $teacher->id)->firstOrFail();
        $assignment = Assignment::where('teacher_id', $teacher->id)->firstOrFail();
        foreach (['admin.dashboard', 'admin.users', 'admin.settings', 'admin.reports'] as $route) {
            $this->actingAs($admin)->get(route($route))->assertOk();
        }
        $this->actingAs($admin)->get(route('admin.users.edit', $student))->assertOk();
        foreach (['teacher.dashboard', 'teacher.grades', 'teacher.materials', 'teacher.assignments', 'teacher.students',
            'teacher.questions', 'teacher.analytics', 'ai.index'] as $route) {
            $this->actingAs($teacher)->get(route($route))->assertOk();
        }
        $this->actingAs($teacher)->get(route('teacher.materials.edit', $material))->assertOk();
        $this->actingAs($teacher)->get(route('teacher.assignments.edit', $assignment))->assertOk();
        $this->actingAs($teacher)->get(route('teacher.students.show', $student))->assertOk();
        foreach (['student.dashboard', 'student.materials', 'student.assignments', 'student.grades', 'student.exercises', 'ai.index'] as $route) {
            $this->actingAs($student)->get(route($route))->assertOk();
        }
    }

    public function test_submission_is_locked_after_the_deadline_and_after_grading(): void
    {
        $assignment = Assignment::firstOrFail();
        $graded = \App\Models\Submission::where('assignment_id', $assignment->id)->whereNotNull('score')->first();
        if ($graded) {   // the demo data already holds a graded answer: it must survive a resubmission
            $this->actingAs($graded->student)->post(route('student.assignments.submit', $assignment), ['answer' => 'timpa'])->assertSessionHasErrors('answer');
            $this->assertSame((float) $graded->score, (float) $graded->fresh()->score);
        }
        $student = $this->unansweredStudent($assignment);
        $this->actingAs($student)->post(route('student.assignments.submit', $assignment), ['answer' => 'x = 6'])->assertSessionHas('success');
        $submission = \App\Models\Submission::where('student_id', $student->id)->where('assignment_id', $assignment->id)->firstOrFail();
        $submission->update(['score' => 88, 'feedback' => 'Bagus']);

        $this->actingAs($student)->post(route('student.assignments.submit', $assignment), ['answer' => 'jawaban baru'])->assertSessionHasErrors('answer');
        $this->assertSame(88.0, (float) $submission->fresh()->score);
        $this->assertSame('x = 6', $submission->fresh()->answer);

        $assignment->update(['due_at' => now()->subHour()]);
        $other = $this->unansweredStudent($assignment);
        $this->actingAs($other)->post(route('student.assignments.submit', $assignment), ['answer' => 'terlambat'])->assertSessionHasErrors('answer');
        $this->assertDatabaseMissing('submissions', ['student_id' => $other->id, 'assignment_id' => $assignment->id]);
    }

    public function test_account_with_learning_data_is_not_deleted(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $grades = \App\Models\Grade::where('teacher_id', $teacher->id)->count();
        $this->assertGreaterThan(0, $grades);

        $this->actingAs($admin)->delete(route('admin.users.destroy', $teacher))->assertSessionHas('warning');
        $this->assertDatabaseHas('users', ['id' => $teacher->id]);
        $this->assertSame($grades, \App\Models\Grade::where('teacher_id', $teacher->id)->count());

        $fresh = User::create(['school_id' => $admin->school_id, 'name' => 'Guru Baru', 'username' => 'guru.baru',
            'email' => 'guru.baru@demo.tanya.guru', 'password' => 'Rahasia!2026x', 'role' => 'teacher', 'active' => true]);
        $this->actingAs($admin)->delete(route('admin.users.destroy', $fresh))->assertSessionHas('success');
        $this->assertDatabaseMissing('users', ['id' => $fresh->id]);
    }

    public function test_admin_edits_and_deletes_master_data_only_when_unused(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $used = Classroom::firstOrFail();
        $this->actingAs($admin)->put(route('admin.classrooms.update', $used), ['name' => '8B Unggulan', 'grade_level' => 8])->assertSessionHas('success');
        $this->assertDatabaseHas('classrooms', ['id' => $used->id, 'name' => '8B Unggulan']);
        $this->actingAs($admin)->delete(route('admin.classrooms.destroy', $used))->assertSessionHas('warning');
        $this->assertDatabaseHas('classrooms', ['id' => $used->id]);

        $empty = Classroom::create(['school_id' => $admin->school_id, 'name' => '9Z', 'grade_level' => 9]);
        $this->actingAs($admin)->delete(route('admin.classrooms.destroy', $empty))->assertSessionHas('success');
        $this->assertDatabaseMissing('classrooms', ['id' => $empty->id]);

        $mtk = Subject::where('code', 'MTK')->firstOrFail();
        $this->actingAs($admin)->put(route('admin.subjects.update', $mtk), ['name' => 'Matematika Wajib', 'code' => 'MTK'])->assertSessionHas('success');
        $this->actingAs($admin)->put(route('admin.subjects.update', $mtk), ['name' => 'Matematika', 'code' => 'IPA'])->assertSessionHasErrors('code');
        $this->actingAs($admin)->delete(route('admin.subjects.destroy', $mtk))->assertSessionHas('warning');
        $this->assertDatabaseHas('subjects', ['id' => $mtk->id, 'name' => 'Matematika Wajib']);
        $this->actingAs($admin)->post(route('admin.subjects.store'), ['name' => 'Duplikat', 'code' => 'MTK'])->assertSessionHasErrors('code');

        $type = AssessmentType::where('name', 'Harian')->firstOrFail();
        $this->actingAs($admin)->put(route('admin.assessment-types.update', $type), ['name' => 'Harian', 'weight' => 25])->assertSessionHas('success');
        $this->assertSame(25.0, (float) $type->fresh()->weight);
        $this->actingAs($admin)->delete(route('admin.assessment-types.destroy', $type))->assertSessionHas('warning');
        $spare = AssessmentType::create(['school_id' => $admin->school_id, 'name' => 'Proyek', 'weight' => 0]);
        $this->actingAs($admin)->delete(route('admin.assessment-types.destroy', $spare))->assertSessionHas('success');

        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $this->actingAs($teacher)->put(route('admin.classrooms.update', $used), ['name' => 'X', 'grade_level' => 8])->assertForbidden();
    }

    public function test_teacher_without_a_teaching_assignment_sees_no_class(): void
    {
        $admin = User::where('username', 'admin')->firstOrFail();
        $teacher = User::create(['school_id' => $admin->school_id, 'name' => 'Guru Baru', 'username' => 'guru.baru',
            'email' => 'guru.baru@demo.tanya.guru', 'password' => 'Rahasia!2026x', 'role' => 'teacher', 'active' => true]);

        $this->actingAs($teacher)->get(route('teacher.dashboard'))->assertOk()->assertSee('belum ditetapkan sebagai guru pengampu')
            ->assertDontSee('Rizki Ananda');
        $this->actingAs($teacher)->get(route('teacher.grades'))->assertRedirect(route('teacher.dashboard'));
        $this->actingAs($teacher)->get(route('teacher.students'))->assertOk()->assertDontSee('Rizki Ananda');
        $this->actingAs($teacher)->get(route('teacher.students.show', User::where('username', 'rizki')->firstOrFail()))->assertForbidden();

        $mtk = Subject::where('code', 'MTK')->firstOrFail();
        $this->actingAs($teacher)->post(route('ai.ask'), ['subject_id' => $mtk->id, 'mode' => 'nilai', 'question' => 'Siapa yang nilainya turun?']);
        $answer = \App\Models\AiMessage::latest('id')->firstOrFail()->answer;
        $this->assertStringContainsString('belum ditetapkan', $answer);
        $this->assertStringNotContainsString('Rizki', $answer);
    }

    public function test_daily_backup_leaves_out_password_hashes(): void
    {
        Storage::fake('local');
        $this->artisan('tanya:backup')->assertSuccessful();
        $file = 'backups/tanya-'.now()->format('Y-m-d').'.json';
        Storage::disk('local')->assertExists($file);
        $data = json_decode(Storage::disk('local')->get($file), true);
        $this->assertNotEmpty($data['tables']['grades']);
        $this->assertArrayNotHasKey('password', $data['tables']['users'][0]);
        $this->assertArrayNotHasKey('remember_token', $data['tables']['users'][0]);

        $admin = User::where('username', 'admin')->firstOrFail();
        $this->actingAs($admin)->post(route('admin.classrooms.store'), ['name' => '9A', 'grade_level' => 9]);
        Storage::disk('local')->assertMissing('backups/latest.json');
    }

    public function test_short_answer_check_rejects_a_long_answer_that_only_contains_the_key(): void
    {
        $match = [\App\Http\Controllers\StudentController::class, 'answerMatches'];
        $this->assertTrue($match('Mitokondria.', 'mitokondria'));
        $this->assertTrue($match('x = 6', '6'));
        $this->assertTrue($match('jawabannya mitokondria', 'mitokondria'));
        $this->assertFalse($match('16', '6'));
        $this->assertFalse($match(str_repeat('kata acak ', 10).'mitokondria', 'mitokondria'));
        $this->assertFalse($match('apa saja', ''));
    }

    public function test_gemini_answer_split_over_several_parts_is_joined(): void
    {
        config(['services.gemini.key' => 'k', 'services.gemini.relay_url' => null, 'services.gemini.relay_token' => null]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [
            ['text' => 'Membandingkan data dulu.', 'thought' => true],
            ['text' => 'Siswa yang nilainya paling rendah adalah'],
            ['text' => ' S03 dengan rata-rata 72.0.'],
        ]]]]])]);
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $subject = Subject::where('code', 'MTK')->firstOrFail();
        $this->actingAs($teacher)->post(route('ai.ask'), ['subject_id' => $subject->id, 'mode' => 'nilai',
            'question' => 'Siapa siswa yang nilainya paling rendah?'])->assertSessionHas('success');
        $answer = \App\Models\AiMessage::latest('id')->firstOrFail()->answer;
        $this->assertStringStartsWith('Siswa yang nilainya paling rendah adalah ', $answer);
        $this->assertStringContainsString('dengan rata-rata 72.0.', $answer);
        $this->assertStringNotContainsString('Membandingkan', $answer);
    }

    public function test_uploaded_material_with_malformed_utf8_is_cleaned_and_indexed(): void
    {
        Storage::fake('local');
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $subject = Subject::where('code', 'IPA')->firstOrFail();
        $text = "Alveolus adalah tempat pertukaran gas oksigen dan karbon dioksida.\x81\xC3 Paru-paru\x00 dilapisi selaput pleura.";
        $file = UploadedFile::fake()->createWithContent('bab8.txt', $text);
        $this->actingAs($teacher)->post(route('teacher.materials.store'), ['classroom_id' => Classroom::firstOrFail()->id,
            'subject_id' => $subject->id, 'title' => 'Sistem Pernapasan Manusia', 'chapter' => 'Bab 8', 'file' => $file])
            ->assertSessionHas('success');
        $material = Material::where('title', 'Sistem Pernapasan Manusia')->firstOrFail();
        $this->assertTrue(mb_check_encoding($material->content, 'UTF-8'));
        $this->assertStringContainsString('pertukaran gas oksigen', $material->content);
        $this->assertStringNotContainsString('?', $material->content);
        $this->assertGreaterThan(0, $material->chunks()->count());
    }

    public function test_word_tables_are_read_from_docx_material(): void
    {
        $word = new \PhpOffice\PhpWord\PhpWord;
        $section = $word->addSection();
        $section->addText('Modul Ajar Tembang Gambuh');
        $table = $section->addTable();
        $table->addRow();
        $table->addCell()->addText('Watak tembang');
        $table->addCell()->addText('Kekeluargaan lan pitutur');
        $path = tempnam(sys_get_temp_dir(), 'tg').'.docx';
        \PhpOffice\PhpWord\IOFactory::createWriter($word, 'Word2007')->save($path);

        $text = app(\App\Services\MaterialTextExtractor::class)->extract($path, 'docx');
        @unlink($path);
        $this->assertStringContainsString('Modul Ajar Tembang Gambuh', $text);
        $this->assertStringContainsString('Watak tembang | Kekeluargaan lan pitutur', $text);
    }

    public function test_text_after_a_less_than_sign_stays_in_the_index(): void
    {
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $material = Material::create(['school_id' => $teacher->school_id, 'teacher_id' => $teacher->id,
            'classroom_id' => Classroom::firstOrFail()->id, 'subject_id' => Subject::where('code', 'MTK')->firstOrFail()->id,
            // "<#-" is how the textbook PDF's maths symbols come out of the parser; strip_tags() took it for a tag.
            'title' => 'Relasi dan Fungsi', 'content' => "Daerah hasilnya adalah {f(x) | x <#-- 5} untuk bilangan asli.\n\n"
                .'<b>Fungsi</b> memasangkan setiap anggota domain tepat satu anggota kodomain.', 'published_at' => now()]);
        app(\App\Services\MaterialIndexer::class)->index($material);
        $indexed = $material->chunks()->pluck('content')->implode(' ');
        $this->assertStringContainsString('untuk bilangan asli', $indexed);
        $this->assertStringContainsString('tepat satu anggota kodomain', $indexed);
        $this->assertStringNotContainsString('<b>', $indexed);
    }

    public function test_ai_question_draft_reads_the_whole_chapter_not_only_its_opening(): void
    {
        config(['services.gemini.key' => 'k', 'services.gemini.relay_url' => null, 'services.gemini.relay_token' => null]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [[
            'text' => '[{"soal": "Apa nama sisi terpanjang segitiga siku-siku?", "kunci": "hipotenusa"}]',
        ]]]]]])]);
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $parts = [];
        for ($i = 1; $i <= 40; $i++) {
            $parts[] = "Bagian {$i}: ".str_repeat('uraian materi teorema pythagoras ', 18).'selesai.';
        }
        $material = Material::create(['school_id' => $teacher->school_id, 'teacher_id' => $teacher->id,
            'classroom_id' => Classroom::firstOrFail()->id, 'subject_id' => Subject::where('code', 'MTK')->firstOrFail()->id,
            'title' => 'Teorema Pythagoras', 'content' => implode("\n\n", $parts), 'published_at' => now()]);
        app(\App\Services\MaterialIndexer::class)->index($material);

        app(\App\Services\QuestionGenerator::class)->draft($material, 1);
        Http::assertSent(fn (HttpRequest $request) => str_contains(json_encode($request->data()), 'Bagian 1:')
            && preg_match('/Bagian 3\d:/', json_encode($request->data())) === 1);
    }

    public function test_asking_ai_does_not_use_up_the_exercise_limit(): void
    {
        $this->noGemini();
        $student = User::where('username', 'rizki')->firstOrFail();
        $subject = Subject::where('code', 'MTK')->firstOrFail();
        for ($i = 0; $i < 6; $i++) {
            $this->actingAs($student)->post(route('ai.ask'), ['subject_id' => $subject->id,
                'question' => 'Bagaimana menyelesaikan persamaan linear?'])->assertRedirect();
        }
        $this->actingAs($student)->post(route('student.exercises.generate'), ['subject_id' => $subject->id])->assertRedirect();
    }

    public function test_answer_context_carries_six_chunks_of_the_best_material(): void
    {
        config(['services.gemini.key' => 'k', 'services.gemini.relay_url' => null, 'services.gemini.relay_token' => null]);
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response(['candidates' => [['content' => ['parts' => [[
            'text' => 'Bunga zigomorf hanya punya satu bidang simetri.',
        ]]]]]])]);
        $teacher = User::where('username', 'guru.matematika')->firstOrFail();
        $parts = [];
        for ($i = 1; $i <= 8; $i++) {
            $parts[] = "Bagian {$i}: bunga zigomorf ".str_repeat('uraian struktur bunga dan bagiannya ', 15).'selesai.';
        }
        $material = Material::create(['school_id' => $teacher->school_id, 'teacher_id' => $teacher->id,
            'classroom_id' => Classroom::firstOrFail()->id, 'subject_id' => Subject::where('code', 'IPA')->firstOrFail()->id,
            'title' => 'Struktur Bunga', 'content' => implode("\n\n", $parts), 'published_at' => now()]);
        app(\App\Services\MaterialIndexer::class)->index($material);
        $student = User::where('username', 'rizki')->firstOrFail();
        $this->actingAs($student)->post(route('ai.ask'), ['subject_id' => $material->subject_id, 'question' => 'Apa itu bunga zigomorf?']);
        Http::assertSent(fn (HttpRequest $request) => preg_match_all('/Bagian \d+:/', json_encode($request->data())) === 6);
    }

    public function test_long_text_without_punctuation_is_cut_into_bounded_chunks(): void
    {
        $chunks = app(\App\Services\MaterialIndexer::class)->split(trim(str_repeat('relasi fungsi himpunan domain kodomain ', 150)));
        $this->assertGreaterThanOrEqual(8, count($chunks));
        foreach ($chunks as $chunk) {
            $this->assertLessThanOrEqual(\App\Services\MaterialIndexer::CHUNK_CHARS, mb_strlen($chunk));
        }
    }
}
