<?php

namespace Database\Seeders;

use App\Models\AssessmentType;
use App\Models\Assignment;
use App\Models\Classroom;
use App\Models\Exercise;
use App\Models\Grade;
use App\Models\Material;
use App\Models\School;
use App\Models\Subject;
use App\Models\Submission;
use App\Models\User;
use App\Services\MaterialIndexer;
use App\Services\RiskService;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        $passwords = [
            'admin' => getenv('DEMO_ADMIN_PASSWORD') ?: null,
            'teacher' => getenv('DEMO_TEACHER_PASSWORD') ?: null,
            'student' => getenv('DEMO_STUDENT_PASSWORD') ?: null,
        ];
        if (app()->environment('production') && collect($passwords)->contains(fn ($value) => blank($value))) {
            throw new RuntimeException('Demo account passwords are missing from the production environment.');
        }
        $passwords = array_map(fn ($value) => $value ?: 'LocalDemo!2026', $passwords);

        $school = School::firstOrCreate(['name' => 'Sekolah Demo']);
        $classroom = Classroom::firstOrCreate(['school_id' => $school->id, 'name' => '8B'], ['grade_level' => 8]);

        // ml_feature = the input column of the early-warning model (Pembelajaran Mesin, Tuned SVC) for this subject.
        $subjects = collect([
            ['code' => 'MTK', 'name' => 'Matematika', 'ml' => 'mapel_mtk'],
            ['code' => 'IPA', 'name' => 'Ilmu Pengetahuan Alam', 'ml' => 'mapel_ipa'],
            ['code' => 'BIN', 'name' => 'Bahasa Indonesia', 'ml' => 'mapel_bind'],
            ['code' => 'BIG', 'name' => 'Bahasa Inggris', 'ml' => 'mapel_bing'],
            ['code' => 'PAI', 'name' => 'Pendidikan Agama Islam', 'ml' => 'mapel_pai'],
            ['code' => 'PKN', 'name' => 'Pendidikan Pancasila', 'ml' => 'mapel_pkn'],
            ['code' => 'IPS', 'name' => 'Ilmu Pengetahuan Sosial', 'ml' => 'mapel_ips'],
            ['code' => 'PJOK', 'name' => 'Pendidikan Jasmani', 'ml' => 'mapel_pjok'],
            ['code' => 'INF', 'name' => 'Informatika', 'ml' => 'mapel_inf'],
            ['code' => 'SBD', 'name' => 'Seni Budaya', 'ml' => 'mapel_seni'],
            ['code' => 'BJW', 'name' => 'Bahasa Jawa', 'ml' => 'mapel_bjawa'],
            ['code' => 'BAR', 'name' => 'Bahasa Arab', 'ml' => 'mapel_barab'],
            ['code' => 'NU', 'name' => 'Ke-NU-an', 'ml' => 'mapel_nu'],
        ])->mapWithKeys(function ($item) use ($school) {
            $subject = Subject::updateOrCreate(['school_id' => $school->id, 'code' => $item['code']], ['name' => $item['name'], 'ml_feature' => $item['ml']]);
            return [$item['code'] => $subject];
        });

        $types = collect([
            'Harian' => 30, 'Tugas' => 20, 'Keterampilan' => 20, 'UTS' => 15, 'UAS' => 15,
        ])->mapWithKeys(function ($weight, $name) use ($school) {
            return [$name => AssessmentType::updateOrCreate(['school_id' => $school->id, 'name' => $name], ['weight' => $weight])];
        });

        User::updateOrCreate(['username' => 'admin'], [
            'school_id' => $school->id, 'name' => 'Admin Sekolah', 'email' => 'admin@demo.tanya.guru',
            'password' => $passwords['admin'], 'role' => 'admin', 'active' => true,
        ]);
        $teacher = User::updateOrCreate(['username' => 'guru.matematika'], [
            'school_id' => $school->id, 'subject_id' => $subjects['MTK']->id, 'name' => 'Siti Rahmawati',
            'email' => 'guru@demo.tanya.guru', 'password' => $passwords['teacher'], 'role' => 'teacher', 'active' => true,
        ]);
        DB::table('teaching_assignments')->updateOrInsert(
            ['teacher_id' => $teacher->id, 'classroom_id' => $classroom->id, 'subject_id' => $subjects['MTK']->id],
            ['created_at' => now(), 'updated_at' => now()],
        );

        $studentNames = ['Rizki Ananda', 'Aulia Safitri', 'Bagas Pratama', 'Dewi Puspitasari', 'Fajar Nugroho', 'Hana Kartika', 'Ilham Maulana', 'Nadia Permata'];
        $students = collect($studentNames)->map(function ($name, $index) use ($school, $classroom, $passwords) {
            $username = $index === 0 ? 'rizki' : 'siswa'.($index + 1);
            return User::updateOrCreate(['username' => $username], [
                'school_id' => $school->id, 'classroom_id' => $classroom->id, 'name' => $name,
                'email' => $username.'@demo.tanya.guru', 'password' => $passwords['student'], 'role' => 'student', 'active' => true,
            ]);
        });

        $mathScores = [
            [76, 64, 74, 78], [82, 79, 84, 80], [84, 72, 76, 78], [77, 65, 72, 74],
            [79, 66, 73, 72], [86, 84, 88, 85], [78, 76, 80, 79], [92, 90, 94, 91],
        ];
        $subjectScores = [
            'IPA' => [77, 84, 76, 78, 74, 88, 80, 91],
            'BIN' => [84, 86, 79, 81, 78, 90, 82, 93],
            'BIG' => [81, 83, 75, 77, 73, 87, 79, 92],
        ];
        // Remaining subjects of the pilot school's curriculum: each student's base level plus a subject offset.
        $base = [78, 84, 76, 75, 74, 87, 81, 92];
        foreach (['PAI' => 3, 'PKN' => 2, 'IPS' => 1, 'PJOK' => 4, 'INF' => 0, 'SBD' => 2, 'BJW' => -1, 'BAR' => -2, 'NU' => 3] as $code => $offset) {
            $subjectScores[$code] = array_map(fn ($value) => $value + $offset, $base);
        }

        Grade::where('school_id', $school->id)->where('title', 'PR Persamaan Linear')->delete();

        foreach ($students as $index => $student) {
            $mathRows = [
                ['Harian', 'Harian 1', $mathScores[$index][0], 21],
                ['Tugas', 'Tugas 1', $mathScores[$index][2], 14],
                ['Keterampilan', 'Keterampilan 1', $mathScores[$index][3], 9],
                ['Harian', 'Harian 2', $mathScores[$index][1], 5],
            ];
            foreach ($mathRows as [$type, $title, $score, $daysAgo]) {
                Grade::updateOrCreate(
                    ['student_id' => $student->id, 'subject_id' => $subjects['MTK']->id, 'assessment_type_id' => $types[$type]->id, 'title' => $title],
                    [
                        'school_id' => $school->id, 'teacher_id' => $teacher->id, 'classroom_id' => $classroom->id,
                        'score' => $score, 'assessed_at' => now()->subDays($daysAgo),
                    ],
                );
            }

            foreach ($subjectScores as $code => $scores) {
                foreach ([
                    ['Harian', 'Harian 1', $scores[$index]],
                    ['Tugas', 'Tugas 1', min(100, $scores[$index] + 2)],
                    ['Keterampilan', 'Keterampilan 1', min(100, $scores[$index] + 1)],
                ] as [$type, $title, $score]) {
                    Grade::updateOrCreate(
                        ['student_id' => $student->id, 'subject_id' => $subjects[$code]->id, 'assessment_type_id' => $types[$type]->id, 'title' => $title],
                        [
                            'school_id' => $school->id, 'teacher_id' => $teacher->id, 'classroom_id' => $classroom->id,
                            'score' => $score, 'assessed_at' => now()->subDays($title === 'Harian 1' ? 20 : ($title === 'Tugas 1' ? 12 : 7)),
                        ],
                    );
                }
            }
        }

        Material::updateOrCreate(
            ['school_id' => $school->id, 'classroom_id' => $classroom->id, 'subject_id' => $subjects['MTK']->id, 'title' => 'Persamaan Linear Satu Variabel'],
            [
                'teacher_id' => $teacher->id, 'chapter' => 'Bab 3', 'source_label' => 'Modul Matematika Kelas VIII, Bab 3',
                'content' => "Persamaan linear satu variabel adalah kalimat terbuka yang memakai tanda sama dengan dan hanya memiliki satu variabel berpangkat satu. Contoh: 3x + 5 = 20. Untuk menyelesaikannya, kurangi kedua ruas dengan 5 sehingga 3x = 15, lalu bagi kedua ruas dengan 3 sehingga x = 5.\n\nPrinsip utama adalah melakukan operasi yang sama pada kedua ruas agar kesetaraan tetap terjaga. Hasil dapat diperiksa dengan memasukkan kembali nilai variabel ke persamaan awal.\n\nPertidaksamaan memakai tanda kurang dari, lebih dari, kurang dari atau sama dengan, atau lebih dari atau sama dengan. Jawabannya biasanya berupa rentang nilai, bukan satu nilai saja.",
                'published_at' => now()->subDays(10),
            ],
        );

        Material::updateOrCreate(
            ['school_id' => $school->id, 'classroom_id' => $classroom->id, 'subject_id' => $subjects['IPA']->id, 'title' => 'Sistem Pencernaan Manusia'],
            [
                'teacher_id' => $teacher->id, 'chapter' => 'Bab 4', 'source_label' => 'Modul IPA Kelas VIII, Bab 4',
                'content' => 'Sistem pencernaan mengubah makanan menjadi zat yang dapat diserap tubuh. Pencernaan dimulai di mulut, dilanjutkan ke kerongkongan, lambung, usus halus, usus besar, lalu sisa dikeluarkan. Enzim pepsin di lambung membantu memecah protein menjadi bagian yang lebih sederhana.',
                'published_at' => now()->subDays(7),
            ],
        );

        $mathAssignment = Assignment::updateOrCreate(
            ['school_id' => $school->id, 'classroom_id' => $classroom->id, 'subject_id' => $subjects['MTK']->id, 'title' => 'PR Persamaan Linear'],
            [
                'teacher_id' => $teacher->id, 'assessment_type_id' => $types['Tugas']->id,
                'description' => 'Selesaikan soal 2x + 6 = 18. Tulis langkah pada kedua ruas dan hasil akhirnya.',
                'due_at' => now()->addDays(4)->setTime(23, 59), 'status' => 'published',
            ],
        );

        Assignment::updateOrCreate(
            ['school_id' => $school->id, 'classroom_id' => $classroom->id, 'subject_id' => $subjects['IPA']->id, 'title' => 'Ringkasan Sistem Pencernaan'],
            [
                'teacher_id' => $teacher->id, 'assessment_type_id' => $types['Tugas']->id,
                'description' => 'Buat bagan urutan organ pencernaan dan jelaskan fungsi utama setiap organ.',
                'due_at' => now()->addDays(7)->setTime(23, 59), 'status' => 'published',
            ],
        );

        foreach ($students->take(6) as $index => $student) {
            Submission::updateOrCreate(
                ['assignment_id' => $mathAssignment->id, 'student_id' => $student->id],
                [
                    'answer' => '2x + 6 = 18, maka 2x = 12 dan x = 6.',
                    'submitted_at' => now()->subDays(1),
                    'score' => $index < 4 ? 80 + $index : null,
                    'feedback' => $index < 4 ? 'Langkah penyelesaian sudah tepat.' : null,
                ],
            );
        }

        Exercise::firstOrCreate(
            ['student_id' => $students->first()->id, 'subject_id' => $subjects['MTK']->id, 'title' => 'Latihan Persamaan Linear 1'],
            [
                'school_id' => $school->id, 'question' => 'Tentukan nilai x pada 4x - 7 = 13.',
                'expected_answer' => 'x = 5',
            ],
        );

        Exercise::firstOrCreate(
            ['student_id' => $students->first()->id, 'subject_id' => $subjects['MTK']->id, 'title' => 'Latihan Persamaan Linear 2'],
            [
                'school_id' => $school->id, 'question' => 'Tentukan nilai x pada 3x + 5 = 20.',
                'expected_answer' => 'x = 5',
            ],
        );

        Exercise::firstOrCreate(
            ['student_id' => $students->first()->id, 'subject_id' => $subjects['IPA']->id, 'title' => 'Latihan Sistem Pencernaan'],
            [
                'school_id' => $school->id, 'question' => 'Organ apa yang menjadi lokasi utama penyerapan sari makanan?',
                'expected_answer' => 'usus halus',
            ],
        );

        foreach ($subjects as $subject) {
            app(RiskService::class)->refreshClass($school->id, $classroom->id, $subject->id);
        }
        Material::where('school_id', $school->id)->get()->each(fn (Material $material) => app(MaterialIndexer::class)->index($material));
        $this->call(MachineLearningSeeder::class);
    }
}
