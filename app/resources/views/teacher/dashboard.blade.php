@extends('layouts.app')
@section('title','Dashboard Guru · TanyaGuru')
@section('page-title',$noClass ? 'Dashboard Guru' : 'Dashboard Kelas '.$classNames)
@section('page-subtitle',auth()->user()->school->name.(auth()->user()->subject ? ' · '.auth()->user()->subject->name : ''))
@section('top-actions')<form method="post" action="{{ route('teacher.predictions.run') }}">@csrf<button class="btn outline">Hitung prediksi model</button></form><a class="btn primary" href="{{ route('teacher.grades') }}">+ Input nilai</a>@endsection
@section('content')
@include('partials.notifications')
@if($noClass)<div class="alert warning">{{ \App\Http\Controllers\TeacherController::NO_CLASS }}</div>@endif
<div class="grid four stats">
    <div class="card stat"><div class="label">Jumlah siswa</div><div class="value">{{ $studentCount }}</div><div class="hint">Kelas yang diajar</div></div>
    <div class="card stat"><div class="label">Rata-rata terbaru</div><div class="value">{{ $scoreTrend->last()?number_format($scoreTrend->last()['average'],1,',','.'):'–' }}</div><div class="hint">{{ $scoreTrend->last()['title'] ?? 'Belum ada nilai' }}</div></div>
    <div class="card stat"><div class="label">Belum dinilai</div><div class="value">{{ $pendingCount }}</div><div class="hint">Jawaban tugas</div></div>
    <div class="card stat warning-stat"><div class="label">Perlu perhatian</div><div class="value">{{ $riskCount }}</div><div class="hint">Indikator kelas aktif</div></div>
</div>

<div class="grid dashboard-grid">
<section class="card panel"><div class="section-head"><div><h2>Siswa yang perlu perhatian</h2><p>Indikator awal dari nilai yang tersimpan.</p></div><a class="btn secondary sm" href="{{ route('teacher.students') }}">Lihat semua</a></div>
@forelse($atRisk as $risk)<div class="list-item"><div class="avatar">{{ collect(explode(' ',$risk->student->name))->take(2)->map(fn($p)=>mb_substr($p,0,1))->join('') }}</div><div class="list-main"><strong>{{ $risk->student->name }}</strong><small>{{ $risk->student->classroom->name }} · {{ $risk->subject->name }}</small></div><span class="score low">{{ number_format($risk->student->grades()->where('subject_id',$risk->subject_id)->avg('score'),0) }}</span><a class="btn secondary sm" href="{{ route('teacher.students.show',$risk->student) }}">Analisa</a></div>@empty<div class="empty">Belum ada siswa berisiko.</div>@endforelse</section>

<section class="card panel research-card"><div class="section-head"><div><h2>Peringatan dini model</h2><p>{{ $predictions->count() }} siswa ditandai model {{ $snapshot?->model_name }}{{ $predictions->first() ? ', dihitung '.$predictions->first()->calculated_at->diffForHumans() : '' }}.</p></div><a class="btn secondary sm" href="{{ route('teacher.analytics') }}">Buka analitik</a></div>
@foreach($predictions->take(4) as $prediction)<div class="list-item"><div class="list-main"><strong>{{ $prediction->student->name }}</strong><small>{{ $prediction->student->classroom->name }} · terendah: {{ implode(', ',$prediction->lowest_subjects) }}</small></div><span class="badge amber">{{ number_format($prediction->probability*100,0) }}%</span><a class="btn secondary sm" href="{{ route('teacher.students.show',$prediction->student) }}">Analisa</a></div>@endforeach
@if($snapshot)<div class="model-highlight"><div><span class="badge blue">{{ $snapshot->model_name }}</span><strong>{{ number_format($snapshot->quota_recall*100,1,',','.') }}%</strong><small>recall risiko dengan kuota {{ $snapshot->quota_percent }}%</small></div><div class="ring" style="--value:{{ $snapshot->quota_recall*100 }}"><span>{{ number_format($snapshot->quota_recall*100,0) }}%</span></div></div><div class="metric-strip"><div><strong>{{ $snapshot->test_students }}</strong><span>siswa uji</span></div><div><strong>{{ $snapshot->quota_flagged_students }}</strong><span>ditandai</span></div><div><strong>{{ number_format($snapshot->roc_auc,3) }}</strong><span>ROC-AUC</span></div></div>@endif
</section>
</div>

<div class="grid two lower-grid">
<section class="card panel"><div class="section-head"><div><h2>Rata-rata nilai per penilaian</h2><p>{{ auth()->user()->subject?->name ?? 'Mata pelajaran utama' }} kelas {{ $classNames ?: '-' }}.</p></div></div><div class="mini-bars">@foreach($scoreTrend as $row)<div class="mini-bar"><small>{{ $row['title'] }}</small><div><span style="width:{{ $row['average'] }}%" class="{{ $loop->last?'amber-bar':'' }}"></span></div><strong>{{ number_format($row['average'],1,',','.') }}</strong></div>@endforeach</div></section>
<section class="card panel"><div class="section-head"><div><h2>Tugas aktif</h2><p>Pengumpulan dari kelas yang diajar.</p></div><a class="btn secondary sm" href="{{ route('teacher.assignments') }}">Kelola</a></div>@forelse($recentAssignments as $assignment)<div class="list-item"><div class="list-icon">{{ $assignment->subject->code }}</div><div class="list-main"><strong>{{ $assignment->title }}</strong><small>{{ $assignment->classroom->name }} · {{ $assignment->submissions_count }} jawaban</small></div><span class="badge blue">{{ $assignment->due_at->diffForHumans() }}</span></div>@empty<div class="empty">Belum ada tugas.</div>@endforelse</section>
</div>
@endsection
