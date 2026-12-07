@extends('layouts.app')
@section('title', 'Insights')
@php
    $fmt = fn ($v) => $v === null ? '–' : number_format((float) $v, 0, ',', '.');
    $cards = [
        'reach' => 'Contas alcançadas',
        'views' => 'Visualizações',
        'accounts_engaged' => 'Contas com engajamento',
        'total_interactions' => 'Interações',
        'likes' => 'Curtidas',
        'comments' => 'Comentários',
        'shares' => 'Compartilhamentos',
        'saves' => 'Salvamentos',
    ];
@endphp
@section('content')
<div class="page-head">
    <div>
        <h1>{{ '@'.$account->username }}</h1>
        <p class="muted">
            {{ $fmt($account->followers_count) }} seguidores
            @if ($followersGrowth !== null)
                · <span class="{{ $followersGrowth >= 0 ? 'up' : 'down' }}">{{ $followersGrowth >= 0 ? '+' : '' }}{{ $fmt($followersGrowth) }} no período</span>
            @endif
            · última coleta {{ $account->last_synced_at?->timezone(config('app.timezone'))->format('d/m H:i') ?? 'nunca' }}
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

<section class="grid-cards" aria-label="Resumo do período">
    @foreach ($cards as $key => $label)
        <div class="stat">
            <span class="stat-label">{{ $label }}</span>
            <span class="stat-value">{{ $fmt($totals[$key] ?? null) }}</span>
        </div>
    @endforeach
</section>
<p class="muted small">Alcance e contas com engajamento são somas diárias, então a mesma pessoa pode contar em mais de um dia. A Meta pode levar até 48 horas para consolidar os números.</p>

<section class="card">
    <h2>Publicações do período <span class="muted">({{ $posts->count() }})</span></h2>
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
                    <td class="caption">
                        <a href="{{ $post->permalink }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($post->caption ?: '(sem legenda)', 70) }}</a>
                    </td>
                    <td>{{ $post->typeLabel() }}</td>
                    <td>{{ $post->posted_at?->timezone(config('app.timezone'))->format('d/m H:i') }}</td>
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
    <h2>Stories dos últimos 7 dias <span class="muted">({{ $stories->count() }})</span></h2>
    <p class="muted small">A Meta só entrega métricas de stories nas primeiras 24 horas. O sistema coleta de hora em hora para não perder esses dados.</p>
    @if ($stories->isNotEmpty())
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Story</th><th>Data</th><th class="num">Alcance</th><th class="num">Views</th><th class="num">Respostas</th><th class="num">Compart.</th><th class="num">Visitas ao perfil</th></tr></thead>
            <tbody>
            @foreach ($stories as $story)
                <tr>
                    <td><a href="{{ $story->permalink }}" target="_blank" rel="noopener">{{ $story->media_type === 'VIDEO' ? 'Vídeo' : 'Imagem' }}</a></td>
                    <td>{{ $story->posted_at?->timezone(config('app.timezone'))->format('d/m H:i') }}</td>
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

<section class="card">
    <h2>Dia a dia</h2>
    @if ($daily->isEmpty())
        <p class="muted">Sem métricas diárias ainda.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Dia</th><th class="num">Seguidores</th><th class="num">Alcance</th><th class="num">Views</th><th class="num">Interações</th><th class="num">Curtidas</th><th class="num">Coment.</th><th class="num">Compart.</th><th class="num">Salvos</th></tr></thead>
            <tbody>
            @foreach ($daily as $date => $row)
                <tr>
                    <td>{{ \Illuminate\Support\Carbon::parse($date)->format('d/m/Y') }}</td>
                    <td class="num">{{ $fmt($row['followers'] ?? null) }}</td>
                    <td class="num">{{ $fmt($row['reach'] ?? null) }}</td>
                    <td class="num">{{ $fmt($row['views'] ?? null) }}</td>
                    <td class="num">{{ $fmt($row['total_interactions'] ?? null) }}</td>
                    <td class="num">{{ $fmt($row['likes'] ?? null) }}</td>
                    <td class="num">{{ $fmt($row['comments'] ?? null) }}</td>
                    <td class="num">{{ $fmt($row['shares'] ?? null) }}</td>
                    <td class="num">{{ $fmt($row['saves'] ?? null) }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>
@endsection
