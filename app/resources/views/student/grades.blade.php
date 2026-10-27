@extends('layouts.app')
@section('title','Nilai · TanyaGuru')
@section('page-title','Nilai dan Analisa')
@section('page-subtitle','Pantau perkembangan nilai dan lihat saran belajar yang paling relevan.')
@section('content')
@if($focusRisk)
<div class="analysis-alert {{ $focusRisk->status==='at_risk'?'warning':'info' }}">
    <div class="alert-icon">!</div>
    <div><h2>{{ $focusRisk->status==='at_risk'?'Nilai perlu ditingkatkan':'Perkembanganmu perlu dipantau' }}</h2><p>{{ $focusRisk->factors }} {{ $focusRisk->recommendation }}</p></div>
    <span class="badge {{ $focusRisk->status==='at_risk'?'amber':'blue' }}">{{ $focusRisk->subject->name }}</span>
</div>
@endif

@if($focusSubject)
<div class="grid four stats assessment-stats">
    @foreach($grades->where('subject_id',$focusSubject->id)->sortBy('assessed_at') as $grade)
    <div class="card stat"><div class="label">{{ $grade->title }}</div><div class="value">{{ number_format($grade->score,0) }}</div><div class="hint">{{ $grade->assessmentType->name }} · {{ $grade->assessed_at->format('d M') }}</div></div>
    @endforeach
</div>
@endif

<div class="grid detail-grid student-analysis-grid">
    @include('partials.score-trend',['trend'=>$trend,'title'=>'Perkembangan nilai '.($focusSubject?->name ?? ''),'subtitle'=>'Nilaimu dibandingkan rata-rata kelas','primaryLabel'=>'Nilaimu'])
    <section class="card panel recommendation-card"><div class="section-head"><div><h2>Saran belajar</h2><p>Langkah kecil untuk minggu ini.</p></div></div><ol class="recommendation-list"><li><span>1</span><div><strong>Kerjakan latihan personal</strong><small>{{ $focusRisk?->recommendation ?? 'Pertahankan pola belajarmu dan lanjutkan latihan.' }}</small></div></li><li><span>2</span><div><strong>Ulangi materi tersulit</strong><small>Fokus pada mata pelajaran dengan nilai yang masih di bawah rata-rata kelas.</small></div></li><li><span>3</span><div><strong>Cek hasil berikutnya</strong><small>Lihat apakah nilaimu membaik setelah latihan.</small></div></li></ol></section>
</div>

<section class="card panel subject-comparison"><div class="section-head"><div><h2>Perbandingan mata pelajaran</h2><p>Rata-rata nilaimu dibandingkan rata-rata kelas.</p></div></div><div class="subject-bars">@forelse($subjectAverages as $row)<div class="subject-bar-row"><strong>{{ $row['subject']->name }}</strong><div class="subject-track"><span style="width:{{ $row['average'] }}%" class="{{ $row['average']<$row['class_average']?'below':'' }}"></span><i style="left:{{ $row['class_average'] }}%" title="Rata-rata kelas {{ number_format($row['class_average'],1,',','.') }}"></i></div><b>{{ number_format($row['average'],1,',','.') }}</b><small>Kelas {{ number_format($row['class_average'],1,',','.') }}</small></div>@empty<div class="empty">Belum ada nilai untuk dibandingkan.</div>@endforelse</div></section>

<section class="card panel"><div class="section-head"><div><h2>Riwayat nilai</h2><p>{{ $grades->count() }} penilaian tersimpan.</p></div></div><div class="table-wrap"><table><thead><tr><th>Tanggal</th><th>Mata pelajaran</th><th>Jenis</th><th>Penilaian</th><th>Nilai</th></tr></thead><tbody>@forelse($grades as $grade)<tr><td>{{ $grade->assessed_at->format('d/m/Y') }}</td><td>{{ $grade->subject->name }}</td><td>{{ $grade->assessmentType->name }}</td><td>{{ $grade->title }}</td><td class="score {{ $grade->score<70?'low':'' }}">{{ number_format($grade->score,0) }}</td></tr>@empty<tr><td colspan="5" class="empty">Belum ada nilai.</td></tr>@endforelse</tbody></table></div></section>
@endsection
