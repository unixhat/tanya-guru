# TanyaGuru

[![tests](https://github.com/unixhat/tanya-guru/actions/workflows/tests.yml/badge.svg)](https://github.com/unixhat/tanya-guru/actions/workflows/tests.yml)

**Bahasa Indonesia** · [English](#english)

Aplikasi web untuk sekolah, dibangun dengan Laravel 13 dan MySQL: materi pelajaran, tugas, nilai, peringatan dini bagi
siswa yang berisiko (model pembelajaran mesin yang disajikan oleh API FastAPI), dan Tanya AI yang menjawab hanya dari
materi sekolah sendiri (pencarian BM25, jawaban disusun Google Gemini) dan selalu menyebutkan sumbernya.
Demo: https://tanya.guru (hanya data demo dengan nama fiktif).

Projek akhir mata kuliah Web Programming, Universitas Nusa Mandiri, kelas 12.8A.12, Kelompok 1:
Heriyanto (12250129) dan Ahmad Faozi (12250156).

| Dashboard guru | Beranda siswa dengan peringatan dini |
|---|---|
| ![Dashboard guru](docs/screenshots/dashboard-guru.png) | ![Beranda siswa](docs/screenshots/beranda-siswa.png) |
| **Tanya AI berbasis materi sekolah** | **Analitik model early warning** |
| ![Tanya AI](docs/screenshots/tanya-ai.png) | ![Analitik model](docs/screenshots/analitik-model.png) |

### Fitur per peran

| Peran | Fitur |
|---|---|
| Admin | Akun pengguna, kelas, mata pelajaran, jenis penilaian dan bobot, guru pengampu, laporan nilai Excel dan PDF |
| Guru | Materi (PDF, DOCX, TXT), tugas dan penilaian jawaban, Soal AI, input nilai, analisa siswa, prediksi model, Tanya AI materi dan nilai kelas |
| Siswa | Beranda dengan peringatan dini, materi, tugas, nilai dan analisa, latihan personal, Tanya AI |
| Sistem | Cadangan data harian pukul 00.30, prediksi siswa berisiko harian pukul 01.00 |

### Struktur repositori

| Folder | Isi |
|---|---|
| `app/` | Aplikasi Laravel: controller, service, view, migration, seeder, pengujian PHPUnit |
| `ml/` | API prediksi (FastAPI) untuk peringatan dini; berkas model terlatih tidak disertakan |
| `infra/web/` | Deployment produksi: Docker Compose, Dockerfile, Caddyfile (FrankenPHP), entrypoint |

### Menjalankan di komputer lokal

Kebutuhan: PHP 8.3 atau lebih baru (ekstensi pdo_mysql, mbstring, intl, zip, gd, bcmath, fileinfo), Composer 2, MySQL 8.

```
cd app
composer install
cp .env.example .env          # lalu isi DB_CONNECTION=mysql dan nilai DB_*
php artisan key:generate
php artisan migrate --seed
php artisan serve             # http://127.0.0.1:8000
```

Seeder membuat sekolah demo. Di lokal, semua akun demo (`admin`, `guru.matematika`, `rizki`, `siswa2` sampai `siswa8`)
memakai kata sandi `LocalDemo!2026` selama variabel `DEMO_*_PASSWORD` kosong. Tanpa `GEMINI_API_KEY`, Tanya AI menjawab
dengan potongan materi yang paling cocok; tanpa `ML_API_URL`, prediksi tidak diperbarui.

Pengujian: `php artisan test` (SQLite di memori; Gemini dan API prediksi digantikan respons palsu). Pengujian yang sama
dijalankan GitHub Actions pada setiap push.

### Deployment

Lihat `infra/web/compose.yaml`: lima container (aplikasi, MySQL, API prediksi, penjadwal, Cloudflare Tunnel). Container
aplikasi menjalankan migration dan menyusun cache setiap kali mulai. Panduan lengkap instalasi, penggunaan, dan
pemeliharaan ada di Manual Book projek ini.

---

## English

A web application for schools, built with Laravel 13 and MySQL: learning materials, assignments, grades, an early
warning for students at risk (a machine learning model served by a FastAPI service), and Tanya AI, which answers only
from the school's own materials (BM25 retrieval, answers composed by Google Gemini) and always names its source.
Demo: https://tanya.guru (demo data with fictional names only).

Final project of the Web Programming course, Universitas Nusa Mandiri, class 12.8A.12, Kelompok 1:
Heriyanto (12250129) and Ahmad Faozi (12250156).

### Features per role

| Role | Features |
|---|---|
| Admin | User accounts, classes, subjects, assessment types and weights, teaching assignments, grade reports in Excel and PDF |
| Teacher | Materials (PDF, DOCX, TXT), assignments and grading, AI-drafted questions, grade input, student analysis, model predictions, Tanya AI on materials and class grades |
| Student | Home page with early warning, materials, assignments, grades and analysis, personal exercises, Tanya AI |
| System | Daily data backup at 00:30, daily at-risk prediction at 01:00 |

### Repository layout

| Folder | Content |
|---|---|
| `app/` | Laravel application: controllers, services, views, migrations, seeders, PHPUnit tests |
| `ml/` | Prediction API (FastAPI) for the early warning; the trained model file is not included |
| `infra/web/` | Production deployment: Docker Compose, Dockerfile, Caddyfile (FrankenPHP), entrypoint |

### Run locally

Requirements: PHP 8.3 or newer (extensions pdo_mysql, mbstring, intl, zip, gd, bcmath, fileinfo), Composer 2, MySQL 8.

```
cd app
composer install
cp .env.example .env          # then set DB_CONNECTION=mysql and the DB_* values
php artisan key:generate
php artisan migrate --seed
php artisan serve             # http://127.0.0.1:8000
```

The seeder creates the demo school. Locally every demo account (`admin`, `guru.matematika`, `rizki`, `siswa2` to
`siswa8`) uses the password `LocalDemo!2026` while the `DEMO_*_PASSWORD` variables are empty. Without `GEMINI_API_KEY`,
Tanya AI answers with the best matching passage of the material; without `ML_API_URL`, predictions are not refreshed.

Tests: `php artisan test` (SQLite in memory; Gemini and the prediction API are faked). GitHub Actions runs the same
suite on every push.

### Deploy

See `infra/web/compose.yaml`: five containers (app, MySQL, prediction API, scheduler, Cloudflare Tunnel). The app
container runs migrations and builds its caches on every start. The full installation, user and maintenance guide is
the project's Manual Book.
