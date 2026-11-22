<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<style>
    body { font-family: "DejaVu Sans", sans-serif; font-size: 10px; color: #1f1f2e; }
    h1 { font-size: 16px; margin: 0 0 2px; }
    p { margin: 0 0 10px; color: #555; }
    table { width: 100%; border-collapse: collapse; }
    th { text-align: left; border-bottom: 1.5px solid #1f1f2e; padding: 5px 4px; }
    td { border-bottom: 1px solid #d9d9e3; padding: 4px; }
    td.num, th.num { text-align: right; }
    .low { color: #a8003f; font-weight: bold; }
</style>
</head>
<body>
<h1>Laporan Nilai Kelas {{ $classroom->name }}</h1>
<p>{{ $classroom->school->name }} · nilai akhir dibobot sesuai jenis penilaian ({{ $weights->count() }} jenis) · dicetak {{ now()->translatedFormat('d F Y H:i') }}</p>
<table>
    <thead><tr><th>No</th><th>Nama siswa</th>@foreach($subjects as $subject)<th class="num">{{ $subject->code }}</th>@endforeach<th class="num">Rata-rata</th></tr></thead>
    <tbody>
    @foreach($rows as $row)
        <tr><td>{{ $loop->iteration }}</td><td>{{ $row['student']->name }}</td>@foreach($subjects as $subject)@php($v=$row['scores'][$subject->id])<td class="num {{ $v!==null && $v<75 ? 'low' : '' }}">{{ $v===null ? '-' : number_format($v,1,',','.') }}</td>@endforeach<td class="num"><strong>{{ $row['average']===null ? '-' : number_format($row['average'],1,',','.') }}</strong></td></tr>
    @endforeach
    </tbody>
</table>
<p style="margin-top:10px">Kode mata pelajaran: {{ $subjects->map(fn($s) => $s->code.' = '.$s->name)->implode('; ') }}. Nilai di bawah 75 dicetak tebal.</p>
</body>
</html>
