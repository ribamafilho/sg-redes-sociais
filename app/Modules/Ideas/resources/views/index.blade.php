@extends('layouts.app')
@section('title', 'Ideias de conteúdo')
@if ($running)
    @push('head')<meta http-equiv="refresh" content="15">@endpush
@endif
@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Conteúdo</div>
        <h1>Ideias de conteúdo</h1>
        <p class="muted">Ideias com roteiro prontas para gravar, criadas pela IA a partir do que mais engaja nos concorrentes, nas hashtags e na sua conta.</p>
    </div>
    <div class="actions">
        <a class="btn secondary" href="{{ route('ideas.profile') }}">Perfil do nicho</a>
    </div>
</div>

@if (! $configured)
    <section class="card setup-card">
        <h2>Falta só ligar a IA</h2>
        <ol>
            <li>Crie uma chave em <a href="https://platform.claude.com/settings/keys" target="_blank" rel="noopener">platform.claude.com</a> (conta da Anthropic, separada do Instagram). O uso é cobrado por lá, em centavos de dólar por lote.</li>
            <li>No SSH, abra o arquivo de configuração: <code>nano ~/sg-redes-sociais/.env</code></li>
            <li>Adicione a linha <code>ANTHROPIC_API_KEY=sua-chave</code>, salve (Ctrl+O, Enter, Ctrl+X) e rode <code>php artisan config:cache</code>.</li>
        </ol>
        <p class="muted small">Não envie a chave por mensagem para ninguém: ela fica só no servidor.</p>
    </section>
@endif

<section class="card">
    <form method="POST" action="{{ route('ideas.generate') }}" class="generate-form">
        @csrf
        <div class="field grow">
            <label for="focus">Tema ou foco (opcional)</label>
            <input id="focus" name="focus" type="text" maxlength="255" placeholder="Ex.: Black Friday, dúvidas sobre roubo de moto, bastidores do atendimento">
        </div>
        <div class="field">
            <label for="count">Quantas</label>
            <select id="count" name="count">@foreach (range(1, 8) as $i)<option value="{{ $i }}" @selected($i == $profile->ideas_per_batch)>{{ $i }}</option>@endforeach</select>
        </div>
        <button class="btn" type="submit" @disabled(! $configured || $running)>{{ $running ? 'Gerando…' : 'Gerar ideias' }}</button>
    </form>
    <p class="muted small sources-line">
        Base atual: {{ $counts['competitors'] }} posts de concorrentes, {{ $counts['hashtags'] }} de hashtags e {{ $counts['own'] }} seus.
        @if ($counts['competitors'] + $counts['hashtags'] === 0)
            Adicione <a href="{{ route('competitors.index') }}">concorrentes</a> e <a href="{{ route('hashtags.index') }}">hashtags</a> para ideias mais certeiras.
        @endif
        @if ($profile->weekly_auto) · Toda semana chegam {{ $profile->ideas_per_batch }} ideias novas automaticamente.@endif
    </p>
    @if ($running)
        <div class="generating"><span class="spinner" aria-hidden="true"></span> Gerando {{ $running->count }} ideias{{ $running->focus ? ' sobre “'.$running->focus.'”' : '' }}… leva de 1 a 3 minutos.</div>
    @elseif ($lastFailed)
        <p class="field-error small">A última geração falhou: {{ $lastFailed->error }}</p>
    @endif
</section>

<div class="status-tabs">
    <a href="{{ route('ideas.index') }}" @class(['active' => ! $status])>Todas</a>
    @foreach (\App\Modules\Ideas\Models\Idea::STATUSES as $k => $label)
        <a href="{{ route('ideas.index', ['situacao' => $k]) }}" @class(['active' => $status === $k])>{{ $label }}</a>
    @endforeach
</div>

@if ($ideas->isEmpty())
    <section class="card empty-state">
        <h2>Nenhuma ideia por aqui ainda</h2>
        <p class="muted">Clique em “Gerar ideias”. Cada ideia vem com gancho, roteiro cena a cena, legenda e hashtags.</p>
    </section>
@else
    <div class="idea-grid">
        @foreach ($ideas as $idea)
            @include('ideas::_idea-card', ['idea' => $idea])
        @endforeach
    </div>
    {{ $ideas->links('ideas::_pagination') }}
@endif
@endsection
