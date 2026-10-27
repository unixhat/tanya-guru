@extends('layouts.app')
@section('title','Latihan · TanyaGuru')
@section('page-title','Latihan Personal')
@section('page-subtitle','Latihan membantu pemahaman dan tidak dihitung sebagai nilai.')
@section('content')
<div class="grid two">@forelse($exercises as $exercise)<article class="card panel"><div class="section-head"><div><span class="badge {{ $exercise->completed_at?'green':'amber' }}">{{ $exercise->completed_at?'Selesai':'Perlu dikerjakan' }}</span><h2 style="margin-top:10px">{{ $exercise->title }}</h2><p>{{ $exercise->subject->name }}</p></div></div><p style="line-height:1.7">{{ $exercise->question }}</p>@if($exercise->feedback)<div class="alert {{ $exercise->completed_at?'success':'warning' }}" style="margin-top:12px">{{ $exercise->feedback }}</div>@endif @if(!$exercise->completed_at)<form method="post" action="{{ route('student.exercises.submit',$exercise) }}">@csrf<div class="field"><label>Jawabanmu</label><input class="input" name="answer" value="{{ $exercise->submitted_answer }}" required></div><button class="btn primary" style="margin-top:10px">Periksa jawaban</button></form>@endif</article>@empty<div class="card empty">Belum ada latihan personal.</div>@endforelse</div>
@endsection
