@extends('layouts.app')
@section('title','Materi · TanyaGuru')
@section('page-title','Materi Pembelajaran')
@section('page-subtitle','Materi yang diterbitkan menjadi sumber jawaban Tanya AI.')
@section('content')
<div class="grid two" style="grid-template-columns:minmax(320px,.8fr) minmax(0,1.2fr)">
<section class="card panel"><div class="section-head"><div><h2>Terbitkan materi</h2><p>Unggah PDF, DOCX, TXT, atau tempel isi materi.</p></div></div><form method="post" enctype="multipart/form-data" action="{{ route('teacher.materials.store') }}">@csrf<div class="form-grid">
<div class="field"><label>Kelas</label><select name="classroom_id" required>@foreach($classrooms as $class)<option value="{{ $class->id }}">{{ $class->name }}</option>@endforeach</select></div><div class="field"><label>Mata pelajaran</label><select name="subject_id" required>@foreach($subjects as $subject)<option value="{{ $subject->id }}" @selected($subject->id===auth()->user()->subject_id)>{{ $subject->name }}</option>@endforeach</select></div>
<div class="field full"><label>Judul</label><input class="input" name="title" required></div><div class="field"><label>Bab</label><input class="input" name="chapter" placeholder="Bab 3"></div><div class="field"><label>Label sumber</label><input class="input" name="source_label" placeholder="Modul kelas VIII, hal. 42"></div>
<div class="field full"><label>Berkas materi</label><input class="input" type="file" name="file" accept=".pdf,.docx,.txt"><span class="small muted">Maksimal 10 MB.</span></div><div class="field full"><label>Isi materi</label><textarea name="content" placeholder="Boleh dikosongkan bila isi dapat diambil dari berkas."></textarea></div>
<div class="field full"><button class="btn primary">Terbitkan materi</button></div></div></form></section>
<section class="card panel"><div class="section-head"><div><h2>Materi terbit</h2><p>{{ $materials->count() }} materi tersedia.</p></div></div>@forelse($materials as $material)<div class="list-item"><div class="list-icon">{{ $material->subject->code }}</div><div class="list-main"><strong>{{ $material->title }}</strong><small>{{ $material->classroom->name }} · {{ $material->chapter ?: 'Tanpa bab' }} · {{ $material->source_label ?: 'Sumber internal' }}</small></div><form method="post" action="{{ route('teacher.materials.destroy',$material) }}" onsubmit="return confirm('Hapus materi ini?')">@csrf @method('delete')<button class="btn danger sm">Hapus</button></form></div>@empty<div class="empty">Belum ada materi.</div>@endforelse</section></div>
@endsection
