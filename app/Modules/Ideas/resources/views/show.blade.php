@extends('layouts.app')
@section('title', $idea->title)
@php
    $pubType = match ($idea->format) { 'carrossel' => 'carousel', 'story' => 'story', 'post' => 'post', default => 'reel' };
@endphp
@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow"><a href="{{ route('ideas.index') }}">Ideias de conteúdo</a></div>
        <h1>{{ $idea->title }}</h1>
        <p class="muted"><span class="type-pill">{{ $idea->formatLabel() }}</span> · {{ $idea->statusLabel() }} · criada em {{ $idea->created_at->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</p>
    </div>
    <div class="actions">
        @foreach (['approved' => 'Vou gravar', 'done' => 'Já gravei', 'discarded' => 'Descartar'] as $k => $label)
            @if ($idea->status !== $k)
                <form method="POST" action="{{ route('ideas.status', $idea) }}">@csrf<input type="hidden" name="status" value="{{ $k }}"><button class="btn {{ $k === 'approved' ? '' : 'secondary' }}" type="submit">{{ $label }}</button></form>
            @endif
        @endforeach
    </div>
</div>

<section class="card hook-card">
    <div class="eyebrow-inline">Gancho (primeiros 2 segundos)</div>
    <p class="hook-text">{{ $idea->hook }}</p>
</section>

<section class="card">
    <h2>Roteiro</h2>
    <div class="table-wrap">
        <table class="table script-table">
            <thead><tr><th>Parte</th><th>O que aparece</th><th>Fala</th><th>Texto na tela</th></tr></thead>
            <tbody>
            @foreach ($idea->script as $step)
                <tr>
                    <td><strong>{{ $step['part'] ?? '' }}</strong></td>
                    <td>{{ $step['visual'] ?? '' }}</td>
                    <td>{{ $step['speech'] ?? '' }}</td>
                    <td>{{ $step['on_screen'] ?? '' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
</section>

<div class="grid-2">
    <section class="card">
        <div class="section-head">
            <h2>Legenda</h2>
            <button type="button" class="btn secondary small" data-copy="#caption-text">Copiar</button>
        </div>
        <pre class="caption-box" id="caption-text">{{ $idea->fullCaption() }}</pre>
        @if ($idea->cta)<p class="small"><strong>Chamada para ação:</strong> {{ $idea->cta }}</p>@endif
        <a class="btn" href="{{ route('publications.create', ['tipo' => $pubType, 'legenda' => $idea->fullCaption()]) }}">Agendar com esta legenda</a>
    </section>
    <section class="card">
        <h2>Por que deve funcionar</h2>
        <p>{{ $idea->why }}</p>
        @if (! empty($idea->inspirations))
            <h3 class="small-heading">Referências</h3>
            <ul class="ref-list">
                @foreach ($idea->inspirations as $ref)
                    <li>@if ($ref['url'])<a href="{{ $ref['url'] }}" target="_blank" rel="noopener">{{ $ref['label'] }}</a>@else{{ $ref['label'] }}@endif</li>
                @endforeach
            </ul>
        @endif
    </section>
</div>

@push('scripts')
<script>
document.querySelectorAll('[data-copy]').forEach(b => b.addEventListener('click', () => {
    navigator.clipboard.writeText(document.querySelector(b.dataset.copy).textContent.trim());
    b.textContent = 'Copiado';
    setTimeout(() => { b.textContent = 'Copiar'; }, 1500);
}));
</script>
@endpush
@endsection
