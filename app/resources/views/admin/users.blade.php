@extends('layouts.app')
@section('title','Pengguna · TanyaGuru')
@section('page-title','Pengguna')
@section('page-subtitle','Akun dibuat sekolah, tanpa pendaftaran mandiri.')
@section('content')
<div class="grid two" style="grid-template-columns:minmax(320px,.75fr) minmax(0,1.4fr)">
<section class="card panel"><div class="section-head"><div><h2>Tambah akun</h2><p>Password minimal 10 karakter.</p></div></div>
<form method="post" action="{{ route('admin.users.store') }}">@csrf<div class="form-grid">
    <div class="field full"><label>Nama lengkap</label><input class="input" name="name" value="{{ old('name') }}" required></div>
    <div class="field"><label>Username</label><input class="input" name="username" value="{{ old('username') }}" required></div>
    <div class="field"><label>Email</label><input class="input" type="email" name="email" value="{{ old('email') }}" required></div>
    <div class="field full"><label>Password sementara</label><input class="input" type="password" name="password" required></div>
    <div class="field"><label>Peran</label><select name="role" required><option value="student">Siswa</option><option value="teacher">Guru</option><option value="admin">Admin</option></select></div>
    <div class="field"><label>Kelas siswa</label><select name="classroom_id"><option value="">Tidak ada</option>@foreach($classrooms as $class)<option value="{{ $class->id }}">{{ $class->name }}</option>@endforeach</select></div>
    <div class="field full"><label>Mata pelajaran utama guru</label><select name="subject_id"><option value="">Tidak ada</option>@foreach($subjects as $subject)<option value="{{ $subject->id }}">{{ $subject->name }}</option>@endforeach</select></div>
    <div class="field full"><button class="btn primary" type="submit">Buat akun</button></div>
</div></form></section>
<section class="card panel"><div class="section-head"><div><h2>Daftar pengguna</h2><p>{{ $users->count() }} akun terdaftar.</p></div></div><div class="table-wrap"><table><thead><tr><th>Nama</th><th>Peran</th><th>Kelas / Mapel</th><th>Status</th><th></th></tr></thead><tbody>
@foreach($users as $user)<tr><td><div class="person"><div class="avatar">{{ mb_substr($user->name,0,2) }}</div><div><strong>{{ $user->name }}</strong><div class="small muted">{{ $user->username }}</div></div></div></td><td><span class="badge blue">{{ ucfirst($user->role) }}</span></td><td>{{ $user->classroom?->name ?? $user->subject?->name ?? 'Semua data' }}</td><td><span class="badge {{ $user->active?'green':'red' }}">{{ $user->active?'Aktif':'Nonaktif' }}</span></td><td><div class="actions"><a class="btn secondary sm" href="{{ route('admin.users.edit',$user) }}">Ubah</a>@if($user->id!==auth()->id())<form method="post" action="{{ route('admin.users.destroy',$user) }}" onsubmit="return confirm('Hapus akun ini?')">@csrf @method('delete')<button class="btn danger sm">Hapus</button></form>@endif</div></td></tr>@endforeach
</tbody></table></div></section></div>
@endsection
