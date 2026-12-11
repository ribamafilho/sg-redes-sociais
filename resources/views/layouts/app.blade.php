<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Painel') · SG Redes Sociais</title>
    <link rel="icon" type="image/png" href="{{ asset('favicon.png') }}">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}?v=10">
    @stack('head')
</head>
<body @class(['guest' => ! auth()->check()])>
@auth
@php
    $nav = [
        ['route' => 'dashboard', 'match' => 'dashboard', 'label' => 'Insights', 'icon' => 'chart'],
        ['route' => 'publications.index', 'match' => 'publications.index|publications.create|publications.edit', 'label' => 'Publicações', 'icon' => 'calendar'],
        ['route' => 'ideas.index', 'match' => 'ideas.*', 'label' => 'Ideias de conteúdo', 'icon' => 'bulb'],
        ['route' => 'publications.lists.index', 'match' => 'publications.lists.*', 'label' => 'Listas de menções', 'icon' => 'at'],
        ['route' => 'competitors.index', 'match' => 'competitors.*', 'label' => 'Concorrentes', 'icon' => 'users'],
        ['route' => 'hashtags.index', 'match' => 'hashtags.*', 'label' => 'Hashtags', 'icon' => 'hash'],
        ['route' => 'automations.index', 'match' => 'automations.*', 'label' => 'Automações', 'icon' => 'bolt'],
        ['route' => 'accounts.index', 'match' => 'accounts.*', 'label' => 'Contas', 'icon' => 'link'],
        ['route' => 'system.index', 'match' => 'system.*', 'label' => 'Sistema', 'icon' => 'shield', 'badge' => $systemBanner['alerts'] ?? 0],
    ];
    $icons = [
        'chart' => '<path d="M4 19V5M4 19h16M8 15l3-4 3 2 5-6"/>',
        'calendar' => '<rect x="4" y="5" width="16" height="15" rx="2"/><path d="M4 10h16M9 3v4M15 3v4"/>',
        'at' => '<circle cx="12" cy="12" r="3.5"/><path d="M15.5 12v1.5a2.5 2.5 0 0 0 5 0V12a8.5 8.5 0 1 0-3.3 6.7"/>',
        'link' => '<path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/>',
        'users' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0 1 13 0M16 4.5a3.5 3.5 0 0 1 0 7M18 14.2a6.5 6.5 0 0 1 3.5 5.8"/>',
        'bulb' => '<path d="M9 18h6M10 21h4M12 3a6 6 0 0 0-3.5 10.9c.6.5 1 1.2 1 2V16h5v-.1c0-.8.4-1.5 1-2A6 6 0 0 0 12 3z"/>',
        'hash' => '<path d="M5 9h14M5 15h14M10 4 8 20M16 4l-2 16"/>',
        'bolt' => '<path d="M13 3 5 14h6l-1 7 8-11h-6l1-7z"/>',
        'shield' => '<path d="M12 3 5 6v5c0 4.5 3 8.3 7 10 4-1.7 7-5.5 7-10V6l-7-3z"/><path d="m9 12 2 2 4-4"/>',
        'logout' => '<path d="M15 4h3a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2h-3M10 16l-4-4 4-4M6 12h10"/>',
    ];
@endphp
<div class="shell">
    <aside class="sidebar" aria-label="Menu principal">
        <a class="brand" href="{{ route('dashboard') }}">
            <img class="brand-mark" src="{{ asset('img/sg-escudo.png') }}" alt="" width="34" height="43">
            <span class="brand-text">SG Redes Sociais<small>Gestão do Instagram</small></span>
        </a>
        <button type="button" class="menu-toggle" aria-controls="main-nav" aria-expanded="false" aria-label="Abrir menu"
            onclick="var o=document.body.classList.toggle('nav-open');this.setAttribute('aria-expanded',o);this.setAttribute('aria-label',o?'Fechar menu':'Abrir menu')">
            <svg viewBox="0 0 24 24" aria-hidden="true"><path class="i-open" d="M4 7h16M4 12h16M4 17h16"/><path class="i-close" d="M6 6l12 12M18 6 6 18"/></svg>
            @if (! empty($systemBanner['alerts']))<b class="nav-badge">{{ $systemBanner['alerts'] }}</b>@endif
        </button>
        <nav id="main-nav">
            @foreach ($nav as $item)
                @continue(! Route::has($item['route']))
                <a href="{{ route($item['route']) }}" @class(['active' => request()->routeIs(...explode('|', $item['match']))])>
                    <svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons[$item['icon']] !!}</svg>
                    <span>{{ $item['label'] }}</span>
                    @if (! empty($item['badge']))<b class="nav-badge">{{ $item['badge'] }}</b>@endif
                </a>
            @endforeach
        </nav>
        <div class="sidebar-foot">
            <span class="user" title="{{ auth()->user()->email }}">{{ auth()->user()->name }}</span>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="nav-button"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $icons['logout'] !!}</svg><span>Sair</span></button>
            </form>
        </div>
    </aside>
    <main class="main">
        <div class="container">
            @if (! empty($systemBanner) && ($systemBanner['cronStale'] || $systemBanner['critical']))
                <div class="system-banner" role="alert">
                    @if ($systemBanner['cronStale'])
                        <strong>O cron parou.</strong> A última chamada foi {{ $systemBanner['cronStale']->diffForHumans() }}: publicações agendadas e automações não estão rodando. Confira o cron-job.org.
                    @else
                        <strong>{{ $systemBanner['critical'] }} {{ $systemBanner['critical'] === 1 ? 'problema precisa' : 'problemas precisam' }} da sua atenção.</strong>
                    @endif
                    <a href="{{ route('system.index') }}">Ver detalhes</a>
                </div>
            @endif
            @include('layouts._alerts')
            @yield('content')
        </div>
    </main>
</div>
@else
<main class="guest-main">
    @include('layouts._alerts')
    @yield('content')
</main>
@endauth
@stack('scripts')
</body>
</html>
