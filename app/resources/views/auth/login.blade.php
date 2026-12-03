<!doctype html>
<html lang="id">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Masuk · TanyaGuru</title><link rel="icon" href="/icon-tg.svg"><link rel="stylesheet" href="/assets/app.css?v=20261203"></head>
<body>
<div class="login-page">
    <section class="login-hero"><div class="login-copy">
        <div class="brand"><img src="/icon-tg.svg" alt=""><span><span class="tanya">Tanya</span><i class="brand-dot"></i><span class="guru">Guru</span></span></div>
        <h1>Belajar lebih terarah, mengajar lebih cepat.</h1>
        <p>Satu ruang untuk materi, tugas, nilai, analisa siswa, dan Tanya AI yang menjawab dari materi sekolah.</p>
        <div class="feature-row"><span class="feature-pill">Jawaban bersumber</span><span class="feature-pill">Peringatan dini</span><span class="feature-pill">Latihan personal</span></div>
    </div></section>
    <section class="login-form-wrap"><div class="login-box">
        <h2>Selamat datang</h2><p>Masuk memakai akun yang dibuat oleh sekolah.</p>
        @if($errors->any())<div class="alert error">{{ $errors->first() }}</div>@endif
        <form method="post" action="/login">@csrf
            <div class="field"><label for="username">Username</label><input class="input" id="username" name="username" value="{{ old('username') }}" autocomplete="username" required autofocus></div>
            <div class="field"><label for="password">Password</label><input class="input" id="password" type="password" name="password" autocomplete="current-password" required></div>
            <label class="small muted" style="display:flex;gap:8px;align-items:center"><input type="checkbox" name="remember" value="1"> Tetap masuk di perangkat ini</label>
            <button class="btn primary" type="submit">Masuk ke TanyaGuru</button>
        </form>
        <div class="login-note"><strong>Demo terbatas.</strong> Data di dalam situs ini memakai identitas fiktif dan hanya untuk pengembangan serta pengujian.</div>
    </div></section>
</div>
</body></html>
