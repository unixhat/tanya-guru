@extends('layouts.app')
@section('title','Analisa Siswa · TanyaGuru')
@section('page-title','Analisa Siswa')
@section('page-subtitle','Pantau posisi nilai dan buka detail perkembangan tiap siswa.')
@section('top-actions')<a class="btn secondary" href="{{ route('teacher.analytics') }}">Analitik model</a>@endsection
@section('content')
<section class="card panel"><div class="section-head"><div><h2>Ringkasan per siswa</h2><p>Keputusan tindak lanjut tetap berada pada guru.</p></div></div><div class="table-wrap"><table><thead><tr><th>Siswa</th><th>Kelas</th><th>Rata-rata</th><th>Status</th><th>Faktor</th><th>Prediksi model</th><th></th></tr></thead><tbody>
@foreach($students as $student)@php($risk=$risks->get($student->id))<tr><td><div class="person"><div class="avatar">{{ collect(explode(' ',$student->name))->take(2)->map(fn($p)=>mb_substr($p,0,1))->join('') }}</div><strong>{{ $student->name }}</strong></div></td><td>{{ $student->classroom->name }}</td><td class="score {{ $student->grades->avg('score')<70?'low':'' }}">{{ $student->grades->count()?number_format($student->grades->avg('score'),1,',','.'):'–' }}</td><td>@if($risk)<span class="badge {{ $risk->status==='at_risk'?'amber':($risk->status==='good'?'green':'blue') }}">{{ $risk->status==='at_risk'?'Perlu perhatian':($risk->status==='good'?'Baik':'Pantau') }}</span>@else<span class="badge blue">Belum dihitung</span>@endif</td><td>{{ $risk?->subject?->name ?? 'Data belum cukup' }}</td><td>@php($prediction=$predictions->get($student->id))@if($prediction)<span class="badge {{ $prediction->flagged?'amber':'green' }}">{{ $prediction->flagged?'Berisiko':'Aman' }} · {{ number_format($prediction->probability*100,0) }}%</span>@else<span class="badge blue">Belum dihitung</span>@endif</td><td><a class="btn secondary sm" href="{{ route('teacher.students.show',$student) }}">Lihat analisa</a></td></tr>@endforeach
</tbody></table></div></section>
@endsection
