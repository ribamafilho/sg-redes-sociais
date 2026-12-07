<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title', 'Painel') · SG Redes Sociais</title>
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body>
@auth
<header class="topbar">
    <a class="brand" href="{{ route('dashboard') }}">SG Redes Sociais</a>
    <nav>
        <a href="{{ route('dashboard') }}" @class(['active' => request()->routeIs('dashboard')])>Insights</a>
        @if (Route::has('publications.index'))
            <a href="{{ route('publications.index') }}" @class(['active' => request()->routeIs('publications.*')])>Publicações</a>
        @endif
        <a href="{{ route('accounts.index') }}" @class(['active' => request()->routeIs('accounts.*')])>Contas</a>
    </nav>
    <form method="POST" action="{{ route('logout') }}">
        @csrf
        <button class="link" type="submit">Sair</button>
    </form>
</header>
@endauth
<main class="container">
    @if (session('status'))
        <div class="alert success" role="status">{{ session('status') }}</div>
    @endif
    @if (session('error'))
        <div class="alert error" role="alert">{{ session('error') }}</div>
    @endif
    @yield('content')
</main>
</body>
</html>
