@extends('layouts.app')
@section('title','Dashboard Guru · TanyaGuru')
@section('page-title','Halo, '.auth()->user()->name.'!')
@section('page-subtitle','Pantau kelas, nilai, dan siswa yang perlu perhatian.')
@section('top-actions')<a class="btn primary" href="{{ route('teacher.grades') }}">+ Input nilai</a>@endsection
@section('content')
<div class="grid three stats"><div class="card stat"><div class="label">Siswa diajar</div><div class="value">{{ $studentCount }}</div><div class="hint">Semua kelas</div></div><div class="card stat"><div class="label">Perlu perhatian</div><div class="value">{{ $riskCount }}</div><div class="hint">Indikator 25% terbawah</div></div><div class="card stat"><div class="label">Belum dinilai</div><div class="value">{{ $pendingCount }}</div><div class="hint">Jawaban tugas</div></div></div>
<div class="grid two">
<section class="card panel"><div class="section-head"><div><h2>Siswa perlu perhatian</h2><p>Indikator awal dari nilai yang tersimpan.</p></div><a class="btn secondary sm" href="{{ route('teacher.students') }}">Lihat analisa</a></div>
@forelse($atRisk as $risk)<div class="list-item"><div class="avatar">{{ mb_substr($risk->student->name,0,2) }}</div><div class="list-main"><strong>{{ $risk->student->name }}</strong><small>{{ $risk->student->classroom->name }} · {{ $risk->subject->name }}</small></div><span class="badge amber">Perlu perhatian</span></div>@empty<div class="empty">Belum ada siswa berisiko.</div>@endforelse</section>
<section class="card panel"><div class="section-head"><div><h2>Tugas terbaru</h2><p>Pengumpulan dari kelas yang diajar.</p></div><a class="btn secondary sm" href="{{ route('teacher.assignments') }}">Kelola tugas</a></div>
@forelse($recentAssignments as $assignment)<div class="list-item"><div class="list-icon">{{ $assignment->subject->code }}</div><div class="list-main"><strong>{{ $assignment->title }}</strong><small>{{ $assignment->classroom->name }} · {{ $assignment->submissions_count }} jawaban · {{ $assignment->due_at->translatedFormat('d M, H:i') }}</small></div></div>@empty<div class="empty">Belum ada tugas.</div>@endforelse</section>
</div>
@endsection
