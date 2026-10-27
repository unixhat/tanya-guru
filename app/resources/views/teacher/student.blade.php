@extends('layouts.app')
@section('title',$student->name.' · Analisa Siswa')
@section('page-title',$student->name)
@section('page-subtitle','Kelas '.$student->classroom->name.' · Data operasional demo')
@section('top-actions')<a class="btn outline" href="{{ route('teacher.students') }}">Kembali</a>@endsection
@section('content')
@if($risk)
<div class="analysis-alert {{ $risk->status==='at_risk'?'warning':'info' }}"><div class="alert-icon">!</div><div><h2>{{ $risk->status==='at_risk'?'Berisiko masuk 25% nilai terendah':'Perlu dipantau' }}</h2><p>{{ $risk->factors }}</p></div><span class="badge {{ $risk->status==='at_risk'?'amber':'blue' }}">{{ $risk->subject->name }}</span></div>
@endif

<div class="grid detail-grid">
    @include('partials.score-trend',['trend'=>$trend,'title'=>'Perkembangan nilai '.($focusSubject?->name ?? ''),'subtitle'=>$student->name.' dibandingkan rata-rata kelas '.$student->classroom->name,'primaryLabel'=>$student->name])
    <section class="card panel recommendation-card"><div class="section-head"><div><h2>Rekomendasi</h2><p>Tindak lanjut untuk guru.</p></div></div><ol class="recommendation-list"><li><span>1</span><div><strong>Latihan personal</strong><small>{{ $risk?->recommendation ?? 'Tambahkan nilai untuk membuat rekomendasi.' }}</small></div></li><li><span>2</span><div><strong>Materi penguatan</strong><small>Gunakan materi pada mata pelajaran dengan rata-rata terendah.</small></div></li><li><span>3</span><div><strong>Pantau penilaian berikutnya</strong><small>Bandingkan hasil latihan dengan nilai terbaru.</small></div></li></ol></section>
</div>

<section class="card panel subject-comparison"><div class="section-head"><div><h2>Nilai semua mata pelajaran</h2><p>Rata-rata siswa dibandingkan rata-rata kelas.</p></div></div><div class="subject-bars">@foreach($subjectAverages as $row)<div class="subject-bar-row"><strong>{{ $row['subject']->name }}</strong><div class="subject-track"><span style="width:{{ $row['average'] }}%" class="{{ $row['average']<$row['class_average']?'below':'' }}"></span><i style="left:{{ $row['class_average'] }}%" title="Rata-rata kelas {{ number_format($row['class_average'],1,',','.') }}"></i></div><b>{{ number_format($row['average'],1,',','.') }}</b><small>Kelas {{ number_format($row['class_average'],1,',','.') }}</small></div>@endforeach</div></section>
@endsection
