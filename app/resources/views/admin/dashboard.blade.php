@extends('layouts.app')
@section('title','Dashboard Admin · TanyaGuru')
@section('page-title','Dashboard Admin')
@section('page-subtitle','Ringkasan data dan akun sekolah.')
@section('top-actions')<a class="btn primary" href="{{ route('admin.users') }}">+ Tambah pengguna</a>@endsection
@section('content')
<div class="grid four stats">
    @foreach([['Siswa',$counts['students'],'Akun aktif'],['Guru',$counts['teachers'],'Pengajar'],['Kelas',$counts['classrooms'],'Terdaftar'],['Mata pelajaran',$counts['subjects'],'Tersedia']] as [$label,$value,$hint])
        <div class="card stat"><div class="label">{{ $label }}</div><div class="value">{{ $value }}</div><div class="hint">{{ $hint }}</div></div>
    @endforeach
</div>
<div class="grid two">
    <section class="card panel"><div class="section-head"><div><h2>Pengguna terbaru</h2><p>Akun terakhir yang tercatat di sistem.</p></div><a class="btn secondary sm" href="{{ route('admin.users') }}">Lihat semua</a></div>
        <div class="list">@foreach($recentUsers as $user)<div class="list-item"><div class="avatar">{{ mb_substr($user->name,0,2) }}</div><div class="list-main"><strong>{{ $user->name }}</strong><small>{{ $user->username }} · {{ ucfirst($user->role) }}</small></div><span class="badge {{ $user->active ? 'green' : 'red' }}">{{ $user->active ? 'Aktif' : 'Nonaktif' }}</span></div>@endforeach</div>
    </section>
    <section class="card panel"><div class="section-head"><div><h2>Konfigurasi sekolah</h2><p>Siapkan master data sebelum guru mengisi pembelajaran.</p></div></div>
        <div class="list"><a class="list-item" href="{{ route('admin.settings') }}"><div class="list-icon">KL</div><div class="list-main"><strong>Kelas dan mata pelajaran</strong><small>Kelola struktur belajar sekolah.</small></div><b>›</b></a><a class="list-item" href="{{ route('admin.settings') }}"><div class="list-icon">%</div><div class="list-main"><strong>Jenis dan bobot penilaian</strong><small>Harian, tugas, keterampilan, UTS, dan UAS.</small></div><b>›</b></a></div>
    </section>
</div>
@endsection
