@extends('layouts.app')
@section('title', 'Entrar')
@section('content')
<section class="card narrow">
    <h1>Entrar</h1>
    <form method="POST" action="{{ url('/login') }}" class="form">
        @csrf
        <label for="email">E-mail</label>
        <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus autocomplete="username">
        @error('email')<p class="field-error">{{ $message }}</p>@enderror

        <label for="password">Senha</label>
        <input id="password" name="password" type="password" required autocomplete="current-password">

        <label class="check"><input type="checkbox" name="remember"> Manter conectado</label>
        <button type="submit" class="btn">Entrar</button>
    </form>
</section>
@endsection
