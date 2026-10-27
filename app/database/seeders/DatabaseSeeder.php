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
use App\Models\User;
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

        $subjects = collect([
            ['code' => 'MTK', 'name' => 'Matematika'],
            ['code' => 'IPA', 'name' => 'Ilmu Pengetahuan Alam'],
            ['code' => 'BIN', 'name' => 'Bahasa Indonesia'],
            ['code' => 'BIG', 'name' => 'Bahasa Inggris'],
        ])->mapWithKeys(function ($item) use ($school) {
            $subject = Subject::firstOrCreate(['school_id' => $school->id, 'code' => $item['code']], ['name' => $item['name']]);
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
        $scores = [64, 78, 71, 66, 88, 84, 76, 92];
        $students = collect($studentNames)->map(function ($name, $index) use ($school, $classroom, $passwords) {
            $username = $index === 0 ? 'rizki' : 'siswa'.($index + 1);
            return User::updateOrCreate(['username' => $username], [
                'school_id' => $school->id, 'classroom_id' => $classroom->id, 'name' => $name,
                'email' => $username.'@demo.tanya.guru', 'password' => $passwords['student'], 'role' => 'student', 'active' => true,
            ]);
        });

        foreach ($students as $index => $student) {
            foreach ([['Harian', 'Harian 1', min(100, $scores[$index] + 5)], ['Harian', 'Harian 2', $scores[$index]], ['Tugas', 'PR Persamaan Linear', min(100, $scores[$index] + 8)]] as [$type, $title, $score]) {
                Grade::updateOrCreate(
                    ['student_id' => $student->id, 'subject_id' => $subjects['MTK']->id, 'assessment_type_id' => $types[$type]->id, 'title' => $title],
                    [
                        'school_id' => $school->id, 'teacher_id' => $teacher->id, 'classroom_id' => $classroom->id,
                        'score' => $score, 'assessed_at' => now()->subDays($title === 'Harian 1' ? 14 : 5),
                    ],
                );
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

        Assignment::firstOrCreate(
            ['school_id' => $school->id, 'classroom_id' => $classroom->id, 'subject_id' => $subjects['MTK']->id, 'title' => 'PR Persamaan Linear'],
            [
                'teacher_id' => $teacher->id, 'assessment_type_id' => $types['Tugas']->id,
                'description' => 'Selesaikan soal 2x + 6 = 18. Tulis langkah pada kedua ruas dan hasil akhirnya.',
                'due_at' => now()->addDays(4)->setTime(23, 59), 'status' => 'published',
            ],
        );

        Exercise::firstOrCreate(
            ['student_id' => $students->first()->id, 'subject_id' => $subjects['MTK']->id, 'title' => 'Latihan Persamaan Linear 1'],
            [
                'school_id' => $school->id, 'question' => 'Tentukan nilai x pada 4x - 7 = 13.',
                'expected_answer' => 'x = 5',
            ],
        );

        app(RiskService::class)->refreshClass($school->id, $classroom->id, $subjects['MTK']->id);
    }
}
