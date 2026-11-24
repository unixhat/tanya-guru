<?php

use App\Models\School;
use App\Services\DatabaseSnapshotService;
use App\Services\ModelPredictionService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('tanya:predict-risk', function (ModelPredictionService $service) {
    foreach (School::pluck('name', 'id') as $id => $name) {
        $r = $service->run($id);
        $this->info("{$name}: {$r['predicted']} dihitung, {$r['flagged']} ditandai, {$r['skipped']} dilewati, {$r['notified']} notifikasi");
    }
})->purpose('Hitung prediksi risiko siswa dengan model pembelajaran mesin (F-20)');

// Every night, after the day's grades are in (design: Penjadwal Sistem, Gambar 3.4 and 3.7).
Schedule::command('tanya:predict-risk')->dailyAt('01:00')->withoutOverlapping();

Artisan::command('tanya:backup', function (DatabaseSnapshotService $service) {
    $this->info('Cadangan data tersimpan: '.$service->capture());
})->purpose('Cadangkan data pembelajaran ke berkas JSON harian (NF-09)');

// Daily backup before the nightly prediction run.
Schedule::command('tanya:backup')->dailyAt('00:30')->withoutOverlapping();
