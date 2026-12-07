@extends('layouts.app')
@section('title', 'Perfil do nicho')
@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow"><a href="{{ route('ideas.index') }}">Ideias de conteúdo</a></div>
        <h1>Perfil do nicho</h1>
        <p class="muted">É o que a IA sabe sobre a sua marca. Quanto mais específico, mais as ideias parecem suas.</p>
    </div>
</div>

@if ($errors->any())
    <div class="alert error" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<form method="POST" action="{{ route('ideas.profile.save') }}" class="card form wide">
    @csrf @method('PUT')
    <label for="business">O que a empresa faz</label>
    <textarea id="business" name="business" rows="3" required>{{ old('business', $profile->business) }}</textarea>

    <label for="audience">Público</label>
    <textarea id="audience" name="audience" rows="2">{{ old('audience', $profile->audience) }}</textarea>

    <label for="region">Região de atuação</label>
    <input id="region" name="region" type="text" value="{{ old('region', $profile->region) }}" placeholder="Ex.: Ceará, com sede em Sobral">

    <label for="tone">Tom de voz</label>
    <textarea id="tone" name="tone" rows="2">{{ old('tone', $profile->tone) }}</textarea>

    <label for="offer">Chamada para ação principal</label>
    <input id="offer" name="offer" type="text" value="{{ old('offer', $profile->offer) }}">

    <label for="avoid">O que evitar</label>
    <textarea id="avoid" name="avoid" rows="2">{{ old('avoid', $profile->avoid) }}</textarea>

    <label for="ideas_per_batch">Ideias por geração</label>
    <select id="ideas_per_batch" name="ideas_per_batch">@foreach (range(1, 8) as $i)<option value="{{ $i }}" @selected($i == old('ideas_per_batch', $profile->ideas_per_batch))>{{ $i }}</option>@endforeach</select>

    <label class="check"><input type="checkbox" name="weekly_auto" value="1" @checked(old('weekly_auto', $profile->weekly_auto))> Gerar ideias novas automaticamente toda semana</label>

    <button type="submit" class="btn">Salvar perfil</button>
</form>
@endsection
