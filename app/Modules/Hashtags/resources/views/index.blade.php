@extends('layouts.app')
@section('title', 'Hashtags')
@php $n = fn ($v) => $v === null ? '–' : number_format($v, 0, ',', '.'); @endphp
@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Mercado</div>
        <h1>Hashtags</h1>
        <p class="muted">Os posts que mais engajam nas hashtags do seu nicho, de qualquer perfil público. Coleta automática uma vez por dia.</p>
    </div>
    <div class="usage-meter" title="A Meta permite consultar até 30 hashtags diferentes a cada 7 dias">
        <span class="muted small">Limite da Meta nesta semana</span>
        <strong>{{ $used }} de {{ \App\Modules\Hashtags\Models\Hashtag::WEEKLY_LIMIT }}</strong>
        <span class="meter"><span style="width: {{ min(100, $used / \App\Modules\Hashtags\Models\Hashtag::WEEKLY_LIMIT * 100) }}%"></span></span>
    </div>
</div>

<section class="card">
    <form method="POST" action="{{ route('hashtags.store') }}" class="add-competitors">
        @csrf
        <label for="names">Adicionar hashtags</label>
        <div class="inline-form">
            <input id="names" name="names" type="text" placeholder="#protecaoveicular #seguroauto" value="{{ old('names') }}" required>
            <button class="btn" type="submit">Adicionar</button>
        </div>
        @error('names')<p class="field-error small">{{ $message }}</p>@enderror
        <p class="muted small">Cada hashtag acompanhada usa 1 das 30 consultas semanais. Prefira hashtags específicas do nicho e da região; as muito genéricas trazem posts de outros assuntos.</p>
    </form>
</section>

@if ($hashtags->contains('status', \App\Modules\Hashtags\Models\Hashtag::STATUS_BLOCKED))
    <section class="card setup-card">
        <h2>A Meta precisa aprovar a busca por hashtag</h2>
        <p class="muted">Suas hashtags estão guardadas e a coleta começa sozinha assim que a Meta liberar. Essa é uma exigência da própria Meta para qualquer app, não um erro do sistema.</p>
        <ol class="steps">
            <li>Em <strong>developers.facebook.com</strong>, abra o app <strong>manySG</strong> › <strong>Análise do app</strong> › <strong>Permissões e recursos</strong>.</li>
            <li>Peça o <strong>Acesso Avançado</strong> ao recurso <strong>Instagram Public Content Access</strong>.</li>
            <li>A Meta pede a verificação da empresa (CNPJ), uma explicação de uso e um vídeo curto mostrando esta tela. A análise costuma levar alguns dias.</li>
        </ol>
        <p class="muted small">Enquanto isso, as abas Concorrentes e Ideias funcionam normalmente.</p>
    </section>
@endif

@if ($hashtags->isEmpty())
    <section class="card empty-state">
        <h2>Adicione de 3 a 8 hashtags do seu nicho</h2>
        <p class="muted">Exemplos: #protecaoveicular, #protecaoautomotiva, #seguroauto, #assistencia24h, #carronovo, e hashtags da sua cidade.</p>
    </section>
@else
<section class="card">
    <div class="tag-list">
        <a href="{{ route('hashtags.index', ['ver' => request('ver')]) }}" @class(['tag-chip', 'active' => ! $selected])>Todas</a>
        @foreach ($hashtags as $h)
            <span @class(['tag-chip', 'active' => $selected?->is($h), 'error' => $h->status === 'error', 'waiting' => $h->status === 'blocked'])>
                <a href="{{ route('hashtags.index', ['tag' => $h->name, 'ver' => request('ver')]) }}" title="{{ $h->last_error ?? $h->media_count.' posts coletados' }}">#{{ $h->name }}</a>
                <form method="POST" action="{{ route('hashtags.destroy', $h) }}" onsubmit="return confirm('Parar de acompanhar #{{ $h->name }}?')">@csrf @method('DELETE')<button type="submit" aria-label="Remover #{{ $h->name }}">×</button></form>
            </span>
        @endforeach
    </div>
    @foreach ($hashtags->where('status', 'error') as $h)
        <p class="field-error small">#{{ $h->name }}: {{ $h->last_error }}</p>
    @endforeach
</section>

<section class="card">
    <div class="section-head">
        <h2>{{ $source === 'top' ? 'Posts em destaque' : 'Postados agora' }} @if ($selected)<span class="muted small">#{{ $selected->name }}</span>@endif</h2>
        <div class="period-tabs" role="group" aria-label="Tipo de lista">
            <a href="{{ request()->fullUrlWithQuery(['ver' => null]) }}" @class(['active' => $source === 'top'])>Destaques (30 dias)</a>
            <a href="{{ request()->fullUrlWithQuery(['ver' => 'recentes']) }}" @class(['active' => $source === 'recent'])>Recentes (24h)</a>
        </div>
    </div>
    @if ($posts->isEmpty())
        <p class="muted">Ainda não há posts coletados aqui.</p>
    @else
        <div class="post-grid">
            @foreach ($posts as $post)
                <a class="post-card" href="{{ $post->permalink }}" target="_blank" rel="noopener">
                    <div class="post-thumb">
                        @if ($post->media_url && $post->media_type !== 'VIDEO')
                            <img src="{{ $post->media_url }}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">
                        @endif
                        <span class="type-pill">{{ ucfirst($post->format()) }}</span>
                    </div>
                    <div class="post-body">
                        <div class="post-owner">#{{ $post->hashtag->name }}</div>
                        <div class="post-stats">
                            <span><strong>{{ $n($post->like_count) }}</strong> curtidas</span>
                            <span><strong>{{ $n($post->comments_count) }}</strong> coment.</span>
                        </div>
                        <p class="post-caption">{{ \Illuminate\Support\Str::limit($post->caption ?: '(sem legenda)', 110) }}</p>
                        <div class="muted small">{{ $post->posted_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</div>
                    </div>
                </a>
            @endforeach
        </div>
        <p class="muted small">A Meta não informa o @ de quem postou: abra o post para ver o perfil.</p>
    @endif
</section>
@endif
@endsection
