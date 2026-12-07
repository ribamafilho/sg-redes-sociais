@extends('layouts.app')
@section('title', 'Entrar')
@section('content')
<section class="login-card">
    <div class="login-brand">
        <img src="{{ asset('img/sg-logo.png') }}" alt="SG Proteção Patrimonial Mutualista" width="240" height="105">
        <h1>Gestão do Instagram</h1>
        <p class="muted">Entre para ver os números e agendar publicações.</p>
    </div>
    <form method="POST" action="{{ url('/login') }}" class="form">
        @csrf
        <label for="email">E-mail</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username">
        @error('email')<p class="field-error">{{ $message }}</p>@enderror

        <label for="password">Senha</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">

        <label class="check"><input type="checkbox" name="remember"> Manter conectado</label>
        <button type="submit" class="btn block">Entrar</button>
    </form>
</section>
@endsection
