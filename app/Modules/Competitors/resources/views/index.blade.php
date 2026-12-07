@extends('layouts.app')
@section('title', 'Concorrentes')
@php
    $n = fn ($v) => $v === null ? '–' : number_format($v, 0, ',', '.');
    $d1 = fn ($v) => $v === null ? '–' : number_format($v, 1, ',', '.');
    $pct = fn ($v) => $v === null ? '–' : number_format($v, 2, ',', '.').'%';
    $maxEng = max(0.01, (float) $summaries->max('engagement'));
    $byEngagement = $summaries->filter(fn ($s) => $s['engagement'] !== null)->sortByDesc('engagement')->values();
@endphp
@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Mercado</div>
        <h1>Concorrentes</h1>
        <p class="muted">Números públicos de perfis do seu nicho, comparados com a sua conta. Coleta automática uma vez por dia.</p>
    </div>
    @include('competitors::_period')
</div>

<section class="card">
    <form method="POST" action="{{ route('competitors.store') }}" class="add-competitors">
        @csrf
        <label for="usernames">Adicionar perfis</label>
        <div class="inline-form">
            <input id="usernames" name="usernames" type="text" placeholder="@concorrente1 @concorrente2" value="{{ old('usernames') }}" required>
            <button class="btn" type="submit">Adicionar</button>
        </div>
        @error('usernames')<p class="field-error small">{{ $message }}</p>@enderror
        <p class="muted small">Só funciona com contas comerciais ou de criador (perfis pessoais e privados não aparecem na API). Até {{ \App\Modules\Competitors\Models\Competitor::MAX }} perfis. Os dados vêm da API oficial e o concorrente não é avisado.</p>
    </form>
</section>

@if ($rivalCount === 0)
    <section class="card empty-state">
        <h2>Comece adicionando 3 a 5 concorrentes</h2>
        <p class="muted">Escolha perfis do mesmo nicho e porte parecido, ou um pouco maiores. Com eles, o sistema mostra quem cresce mais, quanto postam, que formato funciona e os melhores horários.</p>
    </section>
@else

@if ($takeaways)
<section class="card takeaways">
    <h2>Leituras rápidas <span class="muted small">últimos {{ $days }} dias</span></h2>
    <ul>@foreach ($takeaways as $t)<li>{{ $t }}</li>@endforeach</ul>
</section>
@endif

<section class="card">
    <h2>Comparativo <span class="muted small">últimos {{ $days }} dias</span></h2>
    <div class="table-wrap">
        <table class="table compare">
            <thead><tr>
                <th>Perfil</th><th class="num">Seguidores</th><th class="num">Crescimento</th><th class="num">Posts/semana</th>
                <th>Formatos</th><th class="num">Curtidas/post</th><th class="num">Coment./post</th><th class="num">Views/reel</th><th class="num">Engajamento</th><th></th>
            </tr></thead>
            <tbody>
            @foreach ($competitors as $c)
                @php $s = $summaries->first(fn ($x) => $x['competitor']->is($c)); @endphp
                <tr @class(['own-row' => $c->isOwn()])>
                    <td>
                        <a class="profile-cell" href="{{ route('competitors.show', $c) }}">
                            @if ($c->profile_picture_url)<img class="avatar" src="{{ $c->profile_picture_url }}" alt="" referrerpolicy="no-referrer" onerror="this.style.visibility='hidden'">@else<span class="avatar"></span>@endif
                            <span><strong>{{ '@'.$c->username }}</strong>@if ($c->isOwn()) <span class="you-pill">Você</span>@endif<br><span class="muted small">{{ $c->name }}</span></span>
                        </a>
                    </td>
                    @if ($s)
                        <td class="num">{{ $n($s['followers']) }}</td>
                        <td class="num">
                            @if ($s['growth'] === null)
                                <span class="muted small" title="O crescimento aparece depois de 2 dias de coleta">coletando</span>
                            @else
                                <span @class(['up' => $s['growth'] > 0, 'down' => $s['growth'] < 0])>{{ $s['growth'] > 0 ? '+' : '' }}{{ $n($s['growth']) }}</span>
                                <br><span class="muted small">{{ $s['growth_pct'] !== null ? ($s['growth_pct'] > 0 ? '+' : '').number_format($s['growth_pct'], 1, ',', '.').'%' : '' }} em {{ $s['growth_days'] }}d</span>
                            @endif
                        </td>
                        <td class="num">{{ $d1($s['per_week']) }}</td>
                        <td class="formats-cell">@include('competitors::_formats', ['formats' => $s['formats']])</td>
                        <td class="num">{{ $n($s['avg_likes']) }}</td>
                        <td class="num">{{ $n($s['avg_comments']) }}</td>
                        <td class="num">{{ $n($s['avg_views']) }}</td>
                        <td class="num"><strong>{{ $pct($s['engagement']) }}</strong></td>
                    @else
                        <td colspan="8"><span class="badge {{ $c->status === 'pending' ? 'warn' : 'danger' }}">{{ $c->statusLabel() }}</span> <span class="small muted">{{ $c->last_error }}</span></td>
                    @endif
                    <td class="row-actions">
                        @unless ($c->isOwn())
                            <form method="POST" action="{{ route('competitors.destroy', $c) }}" onsubmit="return confirm('Parar de acompanhar {{ '@'.$c->username }}?')">@csrf @method('DELETE')<button class="link danger" type="submit">Remover</button></form>
                        @endunless
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    <div class="format-legend">
        @foreach (\App\Modules\Competitors\Services\CompetitorAnalytics::FORMATS as $k => $label)<span><i class="fmt-{{ $k }}"></i>{{ $label }}</span>@endforeach
    </div>
    <p class="muted small">Engajamento = (curtidas + comentários) ÷ seguidores, na média dos posts do período. Perfis que escondem curtidas aparecem com “–”.</p>
</section>

<div class="grid-2">
    <section class="card">
        <h2>Engajamento por post</h2>
        <p class="muted small">Quanto da base de seguidores interage, em média, com cada post.</p>
        <div class="hbars">
            @foreach ($byEngagement as $s)
                <div @class(['hbar', 'own' => $s['competitor']->isOwn()])>
                    <span class="hbar-label">{{ '@'.$s['competitor']->username }}@if ($s['competitor']->isOwn()) (você)@endif</span>
                    <span class="hbar-track"><span class="hbar-fill" style="width: {{ max(1, $s['engagement'] / $maxEng * 100) }}%"></span></span>
                    <span class="hbar-value">{{ $pct($s['engagement']) }}</span>
                </div>
            @endforeach
        </div>
    </section>
    <section class="card">
        <h2>Melhores horários do nicho</h2>
        <p class="muted small">Engajamento médio dos concorrentes por dia e horário de postagem (horário de Brasília).</p>
        @include('competitors::_heatmap', ['heatmap' => $heatmap])
    </section>
</div>

<section class="card">
    <h2>Posts que mais engajaram <span class="muted small">concorrentes, últimos {{ $days }} dias</span></h2>
    @if ($topPosts->isEmpty())
        <p class="muted">Ainda não há posts no período.</p>
    @else
        @include('competitors::_posts-grid', ['posts' => $topPosts, 'showOwner' => true])
    @endif
</section>
@endif
@endsection
