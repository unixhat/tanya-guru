@extends('layouts.app')
@section('title','Ubah Materi · TanyaGuru')
@section('page-title','Ubah Materi')
@section('page-subtitle',$material->title)
@section('top-actions')<a class="btn outline" href="{{ route('teacher.materials') }}">Kembali</a>@endsection
@section('content')
<section class="card panel"><form method="post" enctype="multipart/form-data" action="{{ route('teacher.materials.update',$material) }}">@csrf @method('put')<div class="form-grid">
<div class="field"><label>Kelas</label><select name="classroom_id" required>@foreach($classrooms as $class)<option value="{{ $class->id }}" @selected($material->classroom_id===$class->id)>{{ $class->name }}</option>@endforeach</select></div><div class="field"><label>Mata pelajaran</label><select name="subject_id" required>@foreach($subjects as $subject)<option value="{{ $subject->id }}" @selected($material->subject_id===$subject->id)>{{ $subject->name }}</option>@endforeach</select></div>
<div class="field full"><label>Judul</label><input class="input" name="title" value="{{ old('title',$material->title) }}" required></div><div class="field"><label>Bab</label><input class="input" name="chapter" value="{{ old('chapter',$material->chapter) }}"></div><div class="field"><label>Label sumber</label><input class="input" name="source_label" value="{{ old('source_label',$material->source_label) }}"></div>
<div class="field full"><label>Ganti berkas (opsional)</label><input class="input" type="file" name="file" accept=".pdf,.docx,.txt"><span class="small muted">Berkas baru menggantikan isi materi. Berkas sekarang: {{ $material->file_name ?: 'tidak ada' }}.</span></div>
<div class="field full"><label>Isi materi</label><textarea name="content" rows="14" required>{{ old('content',$material->content) }}</textarea></div>
<div class="field full"><button class="btn primary">Simpan dan indeks ulang</button></div></div></form></section>
@endsection
