@extends('layouts.app')
@section('title','Tanya AI · TanyaGuru')
@section('page-title','Tanya AI')
@section('page-subtitle','Gemini merangkai jawaban hanya dari materi sekolah dan selalu menyebutkan sumber.')
@section('content')
<section class="card panel" style="min-height:620px;display:flex;flex-direction:column"><div class="alert warning">Tanya AI hanya menggunakan materi sekolah. Gemini membantu merangkai jawaban saat layanannya tersedia, dengan fallback otomatis bila layanan sedang bermasalah.</div><div class="chat" style="flex:1">
@forelse($messages as $message)<div class="message question">{{ $message->question }}</div><div class="message answer">{{ $message->answer }}<div class="source">Sumber: {{ $message->material?->source_label ?? 'Tidak ditemukan di materi' }} · {{ $message->subject->name }}</div></div>@empty<div class="empty">Belum ada percakapan. Coba tanyakan “Bagaimana menyelesaikan 3x + 5 = 20?”</div>@endforelse
</div><form class="chat-compose" method="post" action="{{ route('ai.ask') }}">@csrf<select name="subject_id" required>@foreach($subjects as $subject)<option value="{{ $subject->id }}">{{ $subject->name }}</option>@endforeach</select><input class="input" name="question" maxlength="1000" placeholder="Tulis pertanyaan tentang materi sekolah..." required><button class="btn primary">Kirim</button></form></section>
@endsection
