@extends('layouts.app')
@section('title','Ubah Tugas · TanyaGuru')
@section('page-title','Ubah Tugas')
@section('page-subtitle',$assignment->title)
@section('top-actions')<a class="btn outline" href="{{ route('teacher.assignments') }}">Kembali</a>@endsection
@section('content')
<section class="card panel" style="max-width:820px"><form method="post" enctype="multipart/form-data" action="{{ route('teacher.assignments.update',$assignment) }}">@csrf @method('put')<div class="form-grid">
<div class="field"><label>Kelas</label><select name="classroom_id" required>@foreach($classrooms as $class)<option value="{{ $class->id }}" @selected($assignment->classroom_id===$class->id)>{{ $class->name }}</option>@endforeach</select></div><div class="field"><label>Mata pelajaran</label><select name="subject_id" required>@foreach($subjects as $subject)<option value="{{ $subject->id }}" @selected($assignment->subject_id===$subject->id)>{{ $subject->name }}</option>@endforeach</select></div>
<div class="field"><label>Jenis penilaian</label><select name="assessment_type_id" required>@foreach($assessmentTypes as $type)<option value="{{ $type->id }}" @selected($assignment->assessment_type_id===$type->id)>{{ $type->name }}</option>@endforeach</select></div><div class="field"><label>Status</label><select name="status">@foreach(['published'=>'Terbit','draft'=>'Draf','closed'=>'Ditutup'] as $value=>$label)<option value="{{ $value }}" @selected($assignment->status===$value)>{{ $label }}</option>@endforeach</select></div>
<div class="field full"><label>Judul</label><input class="input" name="title" value="{{ old('title',$assignment->title) }}" required></div><div class="field full"><label>Instruksi</label><textarea name="description" rows="8" required>{{ old('description',$assignment->description) }}</textarea></div>
<div class="field full"><label>Ganti lampiran (opsional)</label><input class="input" type="file" name="attachment" accept=".pdf,.docx,.jpg,.jpeg,.png"><span class="small muted">Lampiran sekarang: {{ $assignment->attachment_name ?: 'tidak ada' }}.</span></div>
<div class="field full"><label>Tenggat</label><input class="input" type="datetime-local" name="due_at" value="{{ $assignment->due_at->format('Y-m-d\TH:i') }}" required></div><div class="field full"><button class="btn primary">Simpan perubahan</button></div></div></form></section>
@endsection
