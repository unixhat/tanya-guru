@extends('layouts.app')
@section('title','Nilai · TanyaGuru')
@section('page-title','Nilai dan Analisa')
@section('page-subtitle','Hanya kamu dan guru yang berwenang yang dapat melihat data ini.')
@section('content')
<div class="grid three stats">@foreach($averages as $subject=>$average)<div class="card stat"><div class="label">{{ $subject }}</div><div class="value">{{ number_format($average,1,',','.') }}</div><div class="progress" style="margin-top:8px"><span style="width:{{ min(100,$average) }}%"></span></div></div>@endforeach</div>
@foreach($risks as $risk)<div class="card risk-card" style="margin-bottom:14px"><h3>{{ $risk->subject->name }} · {{ $risk->status==='at_risk'?'Perlu perhatian':($risk->status==='monitor'?'Dipantau':'Baik') }}</h3><p>{{ $risk->factors }} {{ $risk->recommendation }}</p></div>@endforeach
<section class="card panel"><div class="section-head"><div><h2>Riwayat nilai</h2><p>{{ $grades->count() }} penilaian.</p></div></div><div class="table-wrap"><table><thead><tr><th>Tanggal</th><th>Mata pelajaran</th><th>Jenis</th><th>Penilaian</th><th>Nilai</th></tr></thead><tbody>@foreach($grades as $grade)<tr><td>{{ $grade->assessed_at->format('d/m/Y') }}</td><td>{{ $grade->subject->name }}</td><td>{{ $grade->assessmentType->name }}</td><td>{{ $grade->title }}</td><td class="score {{ $grade->score<70?'low':'' }}">{{ number_format($grade->score,0) }}</td></tr>@endforeach</tbody></table></div></section>
@endsection
