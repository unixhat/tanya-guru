@extends('layouts.app')
@section('title','Soal AI · TanyaGuru')
@section('page-title','Soal AI')
@section('page-subtitle','AI menyusun draf soal dari materi; guru memeriksa lalu mengirimnya sebagai latihan atau tugas.')
@section('content')
<div class="grid two" style="grid-template-columns:minmax(300px,.7fr) minmax(0,1.3fr)">
<section class="card panel"><div class="section-head"><div><h2>Susun draf soal</h2><p>Soal hanya diambil dari materi yang dipilih.</p></div></div>
<form method="post" action="{{ route('teacher.questions.generate') }}">@csrf<div class="form-grid">
<div class="field full"><label>Materi</label><select name="material_id" required>@foreach($materials as $material)<option value="{{ $material->id }}" @selected(($draft['material_id'] ?? null)===$material->id)>{{ $material->classroom->name }} · {{ $material->subject->name }} · {{ $material->chapter ? $material->chapter.' · ' : '' }}{{ $material->title }}</option>@endforeach</select></div>
<div class="field full"><label>Jumlah soal</label><select name="count">@foreach([3,5,1,2,4] as $n)<option value="{{ $n }}">{{ $n }} soal</option>@endforeach</select></div>
<div class="field full"><button class="btn primary">Susun dengan AI</button></div></div></form></section>
<section class="card panel"><div class="section-head"><div><h2>Draf soal</h2><p>{{ $draft ? 'Ubah soal atau kunci bila perlu, lalu pilih cara mengirim.' : 'Draf muncul di sini setelah disusun.' }}</p></div>@if($draft)<span class="badge {{ $draft['provider']==='gemini'?'blue':'amber' }}">{{ $draft['provider']==='gemini'?'Disusun Gemini':'Soal isian dari materi' }}</span>@endif</div>
@if($draft)
<form method="post" action="{{ route('teacher.questions.send') }}">@csrf<input type="hidden" name="material_id" value="{{ $draft['material_id'] }}">
@foreach($draft['questions'] as $i => $item)<div class="form-grid" style="padding:12px 0;border-bottom:1px solid var(--line)"><div class="field full"><label>Soal {{ $i+1 }}</label><textarea name="items[{{ $i }}][question]" rows="2" required>{{ $item['question'] }}</textarea></div><div class="field full"><label>Kunci jawaban</label><input class="input" name="items[{{ $i }}][answer]" value="{{ $item['answer'] }}" required></div></div>@endforeach
<div class="form-grid" style="margin-top:14px">
<div class="field"><label>Kirim sebagai</label><select name="mode" data-mode><option value="latihan">Latihan (tidak dinilai)</option><option value="tugas">Tugas (dinilai)</option></select></div>
<div class="field"><label>Penerima latihan</label><select name="target"><option value="risk">Siswa yang perlu perhatian</option><option value="all">Semua siswa di kelas</option></select></div>
<div class="field"><label>Jenis penilaian tugas</label><select name="assessment_type_id">@foreach($assessmentTypes as $type)<option value="{{ $type->id }}">{{ $type->name }}</option>@endforeach</select></div>
<div class="field"><label>Tenggat tugas</label><input class="input" type="datetime-local" name="due_at" value="{{ now()->addDays(7)->setTime(23,59)->format('Y-m-d\TH:i') }}"></div>
<div class="field full"><button class="btn primary">Kirim ke siswa</button></div></div></form>
@else<div class="empty">Belum ada draf.</div>@endif
</section></div>
@endsection
