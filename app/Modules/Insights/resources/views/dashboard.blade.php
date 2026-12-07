@extends('layouts.app')
@section('title', 'Insights')
@php
    $fmt = fn ($v) => $v === null ? '–' : number_format((float) $v, 0, ',', '.');
    $tz = config('app.timezone');
    $cards = [
        'reach' => 'Contas alcançadas',
        'views' => 'Visualizações',
        'total_interactions' => 'Interações',
        'accounts_engaged' => 'Contas com engajamento',
        'likes' => 'Curtidas',
        'comments' => 'Comentários',
        'shares' => 'Compartilhamentos',
        'saves' => 'Salvamentos',
    ];
    $delta = function (string $key) use ($totals, $previousTotals) {
        $now = $totals[$key] ?? null; $before = $previousTotals[$key] ?? null;
        if ($now === null || ! $before) return null;
        return ($now - $before) / $before * 100;
    };
    $thumb = fn ($m) => $m->thumbnail_url ?: ($m->media_type === 'IMAGE' || $m->media_type === 'CAROUSEL_ALBUM' ? $m->media_url : null);
@endphp
@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Insights</div>
        <h1>{{ '@'.$account->username }}</h1>
        <p class="muted small">
            <strong style="color: var(--text)">{{ $fmt($account->followers_count) }}</strong> seguidores
            @if ($followersGrowth !== null)
                · <span class="kpi-delta {{ $followersGrowth > 0 ? 'up' : ($followersGrowth < 0 ? 'down' : 'flat') }}">{{ $followersGrowth > 0 ? '+' : '' }}{{ $fmt($followersGrowth) }} no período</span>
            @endif
            · atualizado {{ $account->last_synced_at?->timezone($tz)->format('d/m \à\s H:i') ?? 'nunca' }}
        </p>
    </div>
    <div class="actions">
        <form method="GET" action="{{ route('dashboard') }}" class="inline">
            @if ($accounts->count() > 1)
                <select name="conta" aria-label="Conta" onchange="this.form.submit()">
                    @foreach ($accounts as $a)
                        <option value="{{ $a->id }}" @selected($a->id === $account->id)>{{ '@'.$a->username }}</option>
                    @endforeach
                </select>
            @else
                <input type="hidden" name="conta" value="{{ $account->id }}">
            @endif
            <select name="dias" aria-label="Período" onchange="this.form.submit()">
                @foreach ($periods as $p)
                    <option value="{{ $p }}" @selected($p === $days)>Últimos {{ $p }} dias</option>
                @endforeach
            </select>
            <noscript><button class="btn secondary" type="submit">Aplicar</button></noscript>
        </form>
        <form method="POST" action="{{ route('insights.sync', $account) }}">
            @csrf
            <button class="btn" type="submit">Atualizar agora</button>
        </form>
    </div>
</div>

@if ($account->status !== 'active')
    <div class="alert error">A Meta recusou o acesso a esta conta. <a href="{{ route('accounts.index') }}">Reconecte a conta</a>.</div>
@endif

<section class="kpis" aria-label="Resumo dos últimos {{ $days }} dias">
    @foreach ($cards as $key => $label)
        @php $d = $delta($key); @endphp
        <div @class(['kpi', 'primary' => $loop->first])>
            <span class="kpi-label">{{ $label }}</span>
            <span class="kpi-value">{{ $fmt($totals[$key] ?? null) }}</span>
            @if ($d === null)
                <span class="kpi-delta flat">sem comparação ainda</span>
            @else
                <span class="kpi-delta {{ $d > 0.5 ? 'up' : ($d < -0.5 ? 'down' : 'flat') }}">
                    {{ $d > 0.5 ? '▲' : ($d < -0.5 ? '▼' : '•') }} {{ number_format(abs($d), 0, ',', '.') }}% vs. {{ $days }} dias anteriores
                </span>
            @endif
        </div>
    @endforeach
</section>
<p class="note">Alcance e contas com engajamento somam os valores de cada dia. A Meta pode levar até 48 horas para fechar os números.</p>

<div class="grid-2 section-gap">
    <section class="card"><x-line-chart :points="$reachSeries" title="Contas alcançadas por dia" subtitle="Últimos {{ $days }} dias" /></section>
    <section class="card"><x-line-chart :points="$viewsSeries" title="Visualizações por dia" subtitle="Últimos {{ $days }} dias" /></section>
</div>
<div class="grid-2 section-gap">
    <section class="card"><x-line-chart :points="$interactionsSeries" title="Interações por dia" subtitle="Curtidas, comentários, compartilhamentos e salvamentos" /></section>
    <section class="card"><x-line-chart :points="$followersSeries" title="Seguidores" subtitle="Total no fim de cada dia" :zero="false" /></section>
</div>

<section class="card">
    <div class="card-head">
        <h2>Publicações do período <span class="muted">({{ $posts->count() }})</span></h2>
        <span class="muted small">Ordenadas por interações</span>
    </div>
    @if ($posts->isEmpty())
        <p class="muted">Nenhuma publicação coletada neste período. Clique em “Atualizar agora”.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead><tr>
                <th>Publicação</th><th>Tipo</th><th>Data</th>
                <th class="num">Alcance</th><th class="num">Views</th><th class="num">Curtidas</th>
                <th class="num">Coment.</th><th class="num">Compart.</th><th class="num">Salvos</th><th class="num">Interações</th>
            </tr></thead>
            <tbody>
            @foreach ($posts as $post)
                <tr>
                    <td>
                        <div class="media-cell">
                            @if ($thumb($post))<img class="thumb" src="{{ $thumb($post) }}" alt="" loading="lazy" referrerpolicy="no-referrer">@else<span class="thumb"></span>@endif
                            <div class="text"><a href="{{ $post->permalink }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($post->caption ?: '(sem legenda)', 90) }}</a></div>
                        </div>
                    </td>
                    <td><span class="type-pill">{{ $post->typeLabel() }}</span></td>
                    <td class="small">{{ $post->posted_at?->timezone($tz)->format('d/m H:i') }}</td>
                    <td class="num">{{ $fmt($post->metric('reach')) }}</td>
                    <td class="num">{{ $fmt($post->metric('views')) }}</td>
                    <td class="num">{{ $fmt($post->like_count) }}</td>
                    <td class="num">{{ $fmt($post->comments_count) }}</td>
                    <td class="num">{{ $fmt($post->metric('shares')) }}</td>
                    <td class="num">{{ $fmt($post->metric('saved')) }}</td>
                    <td class="num"><strong>{{ $fmt($post->metric('total_interactions')) }}</strong></td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>

<section class="card">
    <div class="card-head">
        <h2>Stories dos últimos 7 dias <span class="muted">({{ $stories->count() }})</span></h2>
        <span class="muted small">A Meta só entrega números de stories nas primeiras 24h; o sistema coleta de hora em hora.</span>
    </div>
    @if ($stories->isEmpty())
        <p class="muted">Nenhum story nos últimos 7 dias.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Story</th><th>Data</th><th class="num">Alcance</th><th class="num">Views</th><th class="num">Respostas</th><th class="num">Compart.</th><th class="num">Visitas ao perfil</th></tr></thead>
            <tbody>
            @foreach ($stories as $story)
                <tr>
                    <td>
                        <div class="media-cell">
                            @if ($thumb($story))<img class="thumb" src="{{ $thumb($story) }}" alt="" loading="lazy" referrerpolicy="no-referrer">@else<span class="thumb"></span>@endif
                            <div class="text"><a href="{{ $story->permalink }}" target="_blank" rel="noopener">{{ $story->media_type === 'VIDEO' ? 'Vídeo' : 'Imagem' }}</a></div>
                        </div>
                    </td>
                    <td class="small">{{ $story->posted_at?->timezone($tz)->format('d/m H:i') }}</td>
                    <td class="num">{{ $fmt($story->metric('reach')) }}</td>
                    <td class="num">{{ $fmt($story->metric('views')) }}</td>
                    <td class="num">{{ $fmt($story->metric('replies')) }}</td>
                    <td class="num">{{ $fmt($story->metric('shares')) }}</td>
                    <td class="num">{{ $fmt($story->metric('profile_visits')) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>
@endsection

@push('scripts')
<script src="{{ asset('js/charts.js') }}?v=1" defer></script>
@endpush
