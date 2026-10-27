@extends('layouts.app')
@section('title','Analisa Siswa · TanyaGuru')
@section('page-title','Analisa Siswa')
@section('page-subtitle','Indikator awal dihitung dari posisi nilai terbaru di dalam kelas.')
@section('content')
<section class="card panel"><div class="section-head"><div><h2>Ringkasan per siswa</h2><p>Keputusan tindak lanjut tetap berada pada guru.</p></div></div><div class="table-wrap"><table><thead><tr><th>Siswa</th><th>Kelas</th><th>Rata-rata</th><th>Status</th><th>Faktor</th><th>Rekomendasi</th></tr></thead><tbody>
@foreach($students as $student)@php($risk=$risks->get($student->id)?->first())<tr><td><div class="person"><div class="avatar">{{ mb_substr($student->name,0,2) }}</div><strong>{{ $student->name }}</strong></div></td><td>{{ $student->classroom->name }}</td><td class="score {{ $student->grades->avg('score')<70?'low':'' }}">{{ $student->grades->count()?number_format($student->grades->avg('score'),1,',','.'):'–' }}</td><td>@if($risk)<span class="badge {{ $risk->status==='at_risk'?'amber':($risk->status==='good'?'green':'blue') }}">{{ $risk->status==='at_risk'?'Perlu perhatian':($risk->status==='good'?'Baik':'Pantau') }}</span>@else<span class="badge blue">Belum dihitung</span>@endif</td><td>{{ $risk?->factors ?? 'Data belum cukup.' }}</td><td>{{ $risk?->recommendation ?? 'Tambahkan nilai terlebih dahulu.' }}</td></tr>@endforeach
</tbody></table></div></section>
@endsection
