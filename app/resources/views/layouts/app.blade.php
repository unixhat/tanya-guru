<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>@yield('title', 'TanyaGuru')</title>
    <link rel="icon" type="image/svg+xml" href="/icon-tg.svg">
    <link rel="stylesheet" href="/assets/app.css?v=20261203">
</head>
<body>
<div class="app-shell">
    <aside class="sidebar">
        <a class="brand" href="{{ route('dashboard') }}"><img src="/icon-tg.svg" alt=""><span><span class="tanya">Tanya</span><i class="brand-dot"></i><span class="guru">Guru</span></span></a>
        <nav class="nav">
            @if(auth()->user()->hasRole('admin'))
                <a class="{{ request()->routeIs('admin.dashboard') ? 'active' : '' }}" href="{{ route('admin.dashboard') }}">@include('partials.icon',['name'=>'home']) Dashboard</a>
                <a class="{{ request()->routeIs('admin.users*') ? 'active' : '' }}" href="{{ route('admin.users') }}">@include('partials.icon',['name'=>'users']) Pengguna</a>
                <a class="{{ request()->routeIs('admin.settings*') ? 'active' : '' }}" href="{{ route('admin.settings') }}">@include('partials.icon',['name'=>'settings']) Data Sekolah</a>
                <a class="{{ request()->routeIs('admin.reports*') ? 'active' : '' }}" href="{{ route('admin.reports') }}">@include('partials.icon',['name'=>'chart']) Laporan Nilai</a>
            @elseif(auth()->user()->hasRole('teacher'))
                <a class="{{ request()->routeIs('teacher.dashboard') ? 'active' : '' }}" href="{{ route('teacher.dashboard') }}">@include('partials.icon',['name'=>'home']) Dashboard</a>
                <a class="{{ request()->routeIs('ai.*') ? 'active' : '' }}" href="{{ route('ai.index') }}">@include('partials.icon',['name'=>'chat']) Tanya AI</a>
                <a class="{{ request()->routeIs('teacher.students*') ? 'active' : '' }}" href="{{ route('teacher.students') }}">@include('partials.icon',['name'=>'trend']) Analisa Siswa</a>
                <a class="{{ request()->routeIs('teacher.analytics') ? 'active' : '' }}" href="{{ route('teacher.analytics') }}">@include('partials.icon',['name'=>'chart']) Analitik Model</a>
                <div class="nav-label">KELOLA</div>
                <a class="{{ request()->routeIs('teacher.grades*') ? 'active' : '' }}" href="{{ route('teacher.grades') }}">@include('partials.icon',['name'=>'chart']) Input Nilai</a>
                <a class="{{ request()->routeIs('teacher.assignments*') ? 'active' : '' }}" href="{{ route('teacher.assignments') }}">@include('partials.icon',['name'=>'task']) Tugas</a>
                <a class="{{ request()->routeIs('teacher.materials*') ? 'active' : '' }}" href="{{ route('teacher.materials') }}">@include('partials.icon',['name'=>'book']) Materi</a>
                <a class="{{ request()->routeIs('teacher.questions*') ? 'active' : '' }}" href="{{ route('teacher.questions') }}">@include('partials.icon',['name'=>'spark']) Soal AI</a>
            @else
                <a class="{{ request()->routeIs('student.dashboard') ? 'active' : '' }}" href="{{ route('student.dashboard') }}">@include('partials.icon',['name'=>'home']) Beranda</a>
                <a class="{{ request()->routeIs('ai.*') ? 'active' : '' }}" href="{{ route('ai.index') }}">@include('partials.icon',['name'=>'chat']) Tanya AI</a>
                <a class="{{ request()->routeIs('student.assignments*') ? 'active' : '' }}" href="{{ route('student.assignments') }}">@include('partials.icon',['name'=>'task']) Tugas</a>
                <a class="{{ request()->routeIs('student.grades*') ? 'active' : '' }}" href="{{ route('student.grades') }}">@include('partials.icon',['name'=>'chart']) Nilai</a>
                <a class="{{ request()->routeIs('student.materials*') ? 'active' : '' }}" href="{{ route('student.materials') }}">@include('partials.icon',['name'=>'book']) Materi</a>
                <a class="{{ request()->routeIs('student.exercises*') ? 'active' : '' }}" href="{{ route('student.exercises') }}">@include('partials.icon',['name'=>'spark']) Latihan</a>
            @endif
        </nav>
        <div class="account-card">
            <div class="avatar">{{ collect(explode(' ', auth()->user()->name))->take(2)->map(fn($p)=>mb_substr($p,0,1))->join('') }}</div>
            <div><strong>{{ auth()->user()->name }}</strong><small>{{ ucfirst(auth()->user()->role) }} · {{ auth()->user()->school->name }}</small></div>
            <form action="{{ route('logout') }}" method="post">@csrf<button class="logout" title="Keluar">↗</button></form>
        </div>
    </aside>
    <main class="main">
        <header class="topbar">
            <div style="display:flex;gap:11px;align-items:flex-start"><button class="mobile-menu" data-menu aria-label="Buka menu">☰</button><div><h1>@yield('page-title')</h1><p>@yield('page-subtitle')</p></div></div>
            <div class="top-actions">@yield('top-actions')</div>
        </header>
        @if(session('success'))<div class="alert success">{{ session('success') }}</div>@endif
        @if(session('warning'))<div class="alert warning">{{ session('warning') }}</div>@endif
        @if($errors->any())<div class="alert error"><strong>Periksa kembali input berikut:</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
        @yield('content')
    </main>
</div>
<script src="/assets/app.js?v=20261129" defer></script>
</body>
</html>
