@extends('layouts.app')
@section('title', '@'.$competitor->username)
@php
    $n = fn ($v) => $v === null ? '–' : number_format($v, 0, ',', '.');
    $d1 = fn ($v) => $v === null ? '–' : number_format($v, 1, ',', '.');
    $pct = fn ($v) => $v === null ? '–' : number_format($v, 2, ',', '.').'%';
    $s = $summary;
    $recent->each(fn ($m) => $m->setRelation('competitor', $competitor));
@endphp
@section('content')
<div class="page-head">
    <div class="profile-head">
        @if ($competitor->profile_picture_url)<img class="avatar lg" src="{{ $competitor->profile_picture_url }}" alt="" referrerpolicy="no-referrer" onerror="this.style.visibility='hidden'">@endif
        <div>
            <div class="eyebrow"><a href="{{ route('competitors.index') }}">Concorrentes</a></div>
            <h1>{{ '@'.$competitor->username }} @if ($competitor->isOwn())<span class="you-pill">Você</span>@endif</h1>
            <p class="muted">{{ $competitor->name }}@if ($competitor->website) · <a href="{{ $competitor->website }}" target="_blank" rel="noopener">{{ parse_url($competitor->website, PHP_URL_HOST) ?: $competitor->website }}</a>@endif</p>
        </div>
    </div>
    <div class="actions">
        @include('competitors::_period')
        <form method="POST" action="{{ route('competitors.refresh', $competitor) }}">@csrf<button class="btn secondary" type="submit">Atualizar agora</button></form>
        <a class="btn secondary" href="https://www.instagram.com/{{ $competitor->username }}/" target="_blank" rel="noopener">Ver no Instagram</a>
    </div>
</div>

@if ($competitor->biography)
    <p class="bio">{{ $competitor->biography }}</p>
@endif
@if ($competitor->status !== 'active')
    <div class="alert error">{{ $competitor->statusLabel() }}. {{ $competitor->last_error }}</div>
@endif

<div class="kpis">
    <div class="kpi primary">
        <span class="kpi-label">Seguidores</span>
        <span class="kpi-value">{{ $n($s['followers']) }}</span>
        @if ($s['growth'] !== null)
            <span @class(['kpi-delta', 'up' => $s['growth'] > 0, 'down' => $s['growth'] < 0, 'flat' => $s['growth'] == 0])>{{ $s['growth'] > 0 ? '+' : '' }}{{ $n($s['growth']) }} em {{ $s['growth_days'] }} dias</span>
        @else
            <span class="kpi-delta flat">crescimento após 2 dias de coleta</span>
        @endif
    </div>
    <div class="kpi"><span class="kpi-label">Posts por semana</span><span class="kpi-value">{{ $d1($s['per_week']) }}</span><span class="kpi-delta flat">{{ $s['posts'] }} posts em {{ $days }} dias</span></div>
    <div class="kpi"><span class="kpi-label">Engajamento por post</span><span class="kpi-value">{{ $pct($s['engagement']) }}</span><span class="kpi-delta flat">dos seguidores</span></div>
    <div class="kpi"><span class="kpi-label">Views por reel</span><span class="kpi-value">{{ $n($s['avg_views']) }}</span><span class="kpi-delta flat">{{ $n($s['avg_likes']) }} curtidas · {{ $n($s['avg_comments']) }} coment. por post</span></div>
</div>
<p class="note">Último post: {{ $s['last_post']?->timezone(config('app.timezone'))->format('d/m/Y H:i') ?? '–' }} · Atualizado {{ $competitor->last_synced_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') ?? 'nunca' }}</p>

<div class="grid-2">
    <section class="card">
        <x-line-chart :points="$followers" title="Seguidores" subtitle="um registro por dia de coleta" :zero="false" />
    </section>
    <section class="card">
        <h2>Formatos</h2>
        <p class="muted small">Divisão dos {{ $s['posts'] }} posts dos últimos {{ $days }} dias.</p>
        @include('competitors::_formats', ['formats' => $s['formats'], 'withLegend' => true])
    </section>
</div>

<section class="card">
    <h2>Melhores horários</h2>
    <p class="muted small">Engajamento médio por dia e horário de postagem deste perfil (horário de Brasília).</p>
    @include('competitors::_heatmap', ['heatmap' => $heatmap])
</section>

<section class="card">
    <h2>Posts que mais engajaram <span class="muted small">últimos {{ $days }} dias</span></h2>
    @if ($topPosts->isEmpty())<p class="muted">Sem posts no período.</p>@else @include('competitors::_posts-grid', ['posts' => $topPosts]) @endif
</section>

<section class="card">
    <h2>Posts recentes</h2>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Data</th><th>Formato</th><th>Legenda</th><th class="num">Curtidas</th><th class="num">Coment.</th><th class="num">Views</th><th class="num">Engajamento</th></tr></thead>
            <tbody>
            @forelse ($recent as $m)
                <tr>
                    <td class="small">{{ $m->posted_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</td>
                    <td><span class="type-pill">{{ ucfirst($m->format()) }}</span></td>
                    <td class="caption"><a href="{{ $m->permalink }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($m->caption ?: '(sem legenda)', 90) }}</a></td>
                    <td class="num">{{ $n($m->like_count) }}</td>
                    <td class="num">{{ $n($m->comments_count) }}</td>
                    <td class="num">{{ $n($m->view_count) }}</td>
                    <td class="num">{{ $competitor->followers_count ? $pct($m->interactions() / $competitor->followers_count * 100) : '–' }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">Nenhum post coletado ainda.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
@endsection
