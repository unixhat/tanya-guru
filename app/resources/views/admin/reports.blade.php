@extends('layouts.app')
@section('title','Laporan Nilai · TanyaGuru')
@section('page-title','Laporan Nilai')
@section('page-subtitle','Nilai akhir per kelas, dibobot sesuai jenis penilaian sekolah.')
@section('top-actions')@if($report)<a class="btn outline" href="{{ route('admin.reports.excel',$report['classroom']) }}">Unduh Excel</a><a class="btn primary" href="{{ route('admin.reports.pdf',$report['classroom']) }}">Unduh PDF</a>@endif
@endsection
@section('content')
<section class="card panel" style="margin-bottom:18px"><form method="get" class="form-grid"><div class="field"><label>Kelas</label><select name="classroom">@foreach($classrooms as $class)<option value="{{ $class->id }}" @selected($report && $report['classroom']->id===$class->id)>{{ $class->name }}</option>@endforeach</select></div><div class="field" style="align-self:end"><button class="btn secondary">Tampilkan</button></div></form></section>
@if($report)
<section class="card panel"><div class="section-head"><div><h2>Kelas {{ $report['classroom']->name }}</h2><p>{{ $report['rows']->count() }} siswa · {{ $report['subjects']->count() }} mata pelajaran · {{ $report['grades']->count() }} nilai tersimpan</p></div></div>
<div class="table-wrap"><table><thead><tr><th>No</th><th>Siswa</th>@foreach($report['subjects'] as $subject)<th title="{{ $subject->name }}">{{ $subject->code }}</th>@endforeach<th>Rata-rata</th></tr></thead><tbody>
@foreach($report['rows'] as $row)<tr><td>{{ $loop->iteration }}</td><td><strong>{{ $row['student']->name }}</strong></td>@foreach($report['subjects'] as $subject)@php($v=$row['scores'][$subject->id])<td class="score {{ $v!==null && $v<75?'low':'' }}">{{ $v===null?'–':number_format($v,1,',','.') }}</td>@endforeach<td class="score"><strong>{{ $row['average']===null?'–':number_format($row['average'],1,',','.') }}</strong></td></tr>@endforeach
</tbody></table></div></section>
@else<div class="card empty">Belum ada kelas.</div>@endif
@endsection
