@extends('layouts.app')
@section('title','Materi · TanyaGuru')
@section('page-title','Materi')
@section('page-subtitle','Materi yang diterbitkan guru untuk kelasmu.')
@section('content')
<div class="grid two">@forelse($materials as $material)<article class="card panel"><div class="section-head"><div><span class="badge blue">{{ $material->subject->name }}</span><h2 style="margin-top:10px">{{ $material->title }}</h2><p>{{ $material->chapter }} · {{ $material->source_label }}</p></div><div class="list-icon">{{ $material->subject->code }}</div></div><p class="small" style="line-height:1.7">{{ \Illuminate\Support\Str::limit($material->content,450) }}</p><div class="actions" style="margin-top:14px"><a class="btn secondary sm" href="{{ route('ai.index') }}">Tanyakan materi ini</a><a class="btn outline sm" href="{{ route('files.material',$material) }}">Unduh {{ $material->file_name ? 'berkas' : 'materi' }}</a></div></article>@empty<div class="card empty">Belum ada materi.</div>@endforelse</div>
@endsection
