@extends('layouts.app')
@section('title','Ubah Akun · TanyaGuru')
@section('page-title','Ubah Akun')
@section('page-subtitle',$user->name.' · '.$user->username)
@section('top-actions')<a class="btn outline" href="{{ route('admin.users') }}">Kembali</a>@endsection
@section('content')
<section class="card panel" style="max-width:720px"><form method="post" action="{{ route('admin.users.update',$user) }}">@csrf @method('put')<div class="form-grid">
    <div class="field full"><label>Nama lengkap</label><input class="input" name="name" value="{{ old('name',$user->name) }}" required></div>
    <div class="field"><label>Username</label><input class="input" value="{{ $user->username }}" disabled></div>
    <div class="field"><label>Email</label><input class="input" type="email" name="email" value="{{ old('email',$user->email) }}" required></div>
    <div class="field"><label>Peran</label><select name="role" required>@foreach(['student'=>'Siswa','teacher'=>'Guru','admin'=>'Admin'] as $value=>$label)<option value="{{ $value }}" @selected($user->role===$value)>{{ $label }}</option>@endforeach</select></div>
    <div class="field"><label>Status</label><select name="active"><option value="1" @selected($user->active)>Aktif</option><option value="0" @selected(!$user->active)>Nonaktif</option></select></div>
    <div class="field"><label>Kelas siswa</label><select name="classroom_id"><option value="">Tidak ada</option>@foreach($classrooms as $class)<option value="{{ $class->id }}" @selected($user->classroom_id===$class->id)>{{ $class->name }}</option>@endforeach</select></div>
    <div class="field"><label>Mata pelajaran utama guru</label><select name="subject_id"><option value="">Tidak ada</option>@foreach($subjects as $subject)<option value="{{ $subject->id }}" @selected($user->subject_id===$subject->id)>{{ $subject->name }}</option>@endforeach</select></div>
    <div class="field full"><label>Password baru</label><input class="input" type="password" name="password" placeholder="Kosongkan bila tidak diganti (minimal 10 karakter)"></div>
    <div class="field full"><button class="btn primary">Simpan perubahan</button></div>
</div></form></section>
@endsection
