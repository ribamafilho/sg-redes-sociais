@extends('layouts.app')
@section('title', 'Automações')
@php $tz = config('app.timezone'); $s = $settings; @endphp
@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Relacionamento</div>
        <h1>Automações</h1>
        <p class="muted">Respostas a comentários e conversas no Direct, no ritmo de uma pessoa: atraso aleatório, respostas variadas, limites por hora e horário de silêncio.</p>
    </div>
</div>

@if ($paused)
    <div class="alert error" role="status">A Meta informou uso alto da API. As automações estão pausadas sozinhas e voltam quando o uso cair.</div>
@endif
@if ($account && $account->status !== 'active')
    <div class="alert error" role="status">A conta precisa ser reconectada. Enquanto isso, nada é respondido.</div>
@endif

<div class="automation-switches">
    <div @class(['switch-card', 'on' => $s->comments_enabled])>
        <div>
            <div class="switch-title">Respostas em comentários</div>
            <div class="muted small">{{ $s->comments_enabled ? 'Ligadas desde '.$s->comments_enabled_at->timezone($tz)->format('d/m H:i').'. Só comentários novos.' : 'Desligadas.' }} {{ $rules->where('active', true)->count() }} regra(s) ativa(s).</div>
        </div>
        <form method="POST" action="{{ route('automations.toggle', 'comentarios') }}">@csrf
            <button type="submit" @class(['btn', 'secondary' => $s->comments_enabled])>{{ $s->comments_enabled ? 'Desligar' : 'Ligar' }}</button>
        </form>
    </div>
    <div @class(['switch-card', 'on' => $s->dm_enabled])>
        <div>
            <div class="switch-title">Fluxos no Direct</div>
            <div class="muted small">{{ $s->dm_enabled ? 'Ligados desde '.$s->dm_enabled_at->timezone($tz)->format('d/m H:i').'.' : 'Desligados.' }} {{ $flows->where('active', true)->count() }} fluxo(s) ativo(s).</div>
        </div>
        <form method="POST" action="{{ route('automations.toggle', 'direct') }}">@csrf
            <button type="submit" @class(['btn', 'secondary' => $s->dm_enabled])>{{ $s->dm_enabled ? 'Desligar' : 'Ligar' }}</button>
        </form>
    </div>
</div>

<div class="health-grid">
    <div class="health-item"><div class="label">Na fila</div><div class="value">{{ $stats['pending'] }}</div>
        <div class="muted small">{{ $stats['nextDue'] ? 'Próxima às '.\Illuminate\Support\Carbon::parse($stats['nextDue'])->timezone($tz)->format('H:i') : 'Nada agendado' }}</div></div>
    <div class="health-item"><div class="label">Respondidos hoje</div><div class="value">{{ $stats['repliedToday'] }}</div>
        <div class="muted small">Limite: {{ $s->daily_limit }} por dia</div></div>
    <div class="health-item"><div class="label">Última hora</div><div class="value">{{ $stats['repliedHour'] }} de {{ $s->hourly_limit }}</div>
        <div class="muted small">Respostas públicas</div></div>
    <div class="health-item"><div class="label">Direct hoje</div><div class="value">{{ $stats['dmsToday'] }}</div>
        <div class="muted small">Mensagens de fluxo enviadas</div></div>
</div>

<nav class="status-tabs" aria-label="Seções">
    @foreach (\App\Modules\Automations\Http\Controllers\AutomationController::TABS as $key => $label)
        <a href="{{ route('automations.index', ['aba' => $key]) }}" @class(['active' => $tab === $key])>{{ $label }}</a>
    @endforeach
</nav>

@if ($tab === 'comentarios')
<section class="card">
    <div class="section-head">
        <h2>Regras de resposta</h2>
        <a class="btn" href="{{ route('automations.rules.create') }}">Nova regra</a>
    </div>
    @if ($rules->isEmpty())
        <p class="muted">Nenhuma regra ainda. Exemplo: quando alguém comentar <strong>"valor"</strong>, <strong>"preço"</strong> ou <strong>"cotação"</strong>, responder "Oi {nome}! Te chamei no Direct 😉" e mandar a cotação por mensagem.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Regra</th><th>Quando o comentário tem</th><th>O que faz</th><th class="num">Usos</th><th></th></tr></thead>
                <tbody>
                @foreach ($rules as $rule)
                    <tr @class(['row-off' => ! $rule->active])>
                        <td><strong>{{ $rule->name }}</strong> @unless ($rule->active)<span class="badge muted-badge">Pausada</span>@endunless</td>
                        <td class="small">{{ $rule->isCatchAll() ? 'Qualquer comentário' : implode(', ', $rule->keywords) }}</td>
                        <td class="small">
                            {{ collect([
                                $rule->replies ? count($rule->replies).' resposta(s) variada(s)' : null,
                                $rule->private_reply ? 'mensagem no Direct' : null,
                                $rule->hide ? 'oculta o comentário' : null,
                            ])->filter()->join(' + ') }}
                        </td>
                        <td class="num">{{ $rule->uses }}</td>
                        <td>
                            <div class="row-actions">
                                <a href="{{ route('automations.rules.edit', $rule) }}">Editar</a>
                                <form method="POST" action="{{ route('automations.rules.toggle', $rule) }}">@csrf<button class="link" type="submit">{{ $rule->active ? 'Pausar' : 'Ativar' }}</button></form>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <p class="muted small">As regras com palavras-chave são testadas na ordem; a de "qualquer comentário" fica por último.</p>
    @endif
</section>

<section class="card">
    <div class="section-head">
        <h2>Comentários recebidos</h2>
        <form method="GET" class="inline">
            <input type="hidden" name="aba" value="comentarios">
            <select name="status" onchange="this.form.submit()" aria-label="Filtrar">
                <option value="">Todos</option>
                @foreach (\App\Modules\Automations\Models\CommentAction::STATUSES as $key => $label)<option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>@endforeach
            </select>
        </form>
    </div>
    @if ($comments->isEmpty())
        <p class="muted">{{ $s->comments_enabled ? 'Nenhum comentário novo desde que a automação foi ligada. A leitura acontece a cada poucos minutos.' : 'Ligue as respostas em comentários para começar.' }}</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Comentário</th><th>Resposta</th><th>Situação</th><th></th></tr></thead>
                <tbody>
                @foreach ($comments as $c)
                    <tr>
                        <td class="caption small">
                            <strong>{{ '@'.$c->username }}</strong> {{ \Illuminate\Support\Str::limit($c->text, 120) }}
                            <div class="muted">{{ $c->commented_at?->timezone($tz)->format('d/m H:i') }} @if ($c->media_permalink)· <a href="{{ $c->media_permalink }}" target="_blank" rel="noopener">ver post</a>@endif</div>
                        </td>
                        <td class="caption small">
                            {{ $c->reply_text ?? '–' }}
                            @if ($c->private_text)<div class="muted">+ Direct: {{ \Illuminate\Support\Str::limit($c->private_text, 80) }}</div>@endif
                            @if ($c->hide)<div class="muted">+ ocultar comentário</div>@endif
                        </td>
                        <td class="small">
                            <span class="badge {{ $c->badgeClass() }}">{{ $c->statusLabel() }}</span>
                            <div class="muted">{{ collect([
                                $c->status === 'pending' ? 'às '.$c->due_at->timezone($tz)->format('d/m H:i') : $c->done_at?->timezone($tz)->format('d/m H:i'),
                                $c->rule?->name,
                            ])->filter()->join(' · ') }}</div>
                            @if ($c->error)<div class="muted">{{ $c->error }}</div>@endif
                        </td>
                        <td>
                            @if ($c->status === 'pending')
                                <form method="POST" action="{{ route('automations.comments.cancel', $c) }}">@csrf<button class="link" type="submit">Não responder</button></form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @include('ideas::_pagination', ['paginator' => $comments])
    @endif
</section>
@endif

@if ($tab === 'direct')
<section class="card">
    <div class="section-head">
        <h2>Fluxos de mensagens</h2>
        <a class="btn" href="{{ route('automations.flows.create') }}">Novo fluxo</a>
    </div>
    <div class="note-box small">
        <strong>Como funciona:</strong> quando alguém manda no Direct uma mensagem com a palavra-chave, o fluxo começa. Cada etapa pode ter até 3 botões de resposta rápida que levam para outra etapa.
        A automação só responde quando a última mensagem da conversa é da pessoa: se alguém da equipe já respondeu, ela fica quieta.
        A Meta só permite responder até 24h depois da última mensagem da pessoa.
        <br><strong>Importante:</strong> até a Meta aprovar o Acesso Avançado do app, os fluxos só funcionam com contas cadastradas como testadoras no app.
    </div>
    @if ($flows->isEmpty())
        <p class="muted">Nenhum fluxo ainda. Exemplo: palavra <strong>"cotação"</strong> → "Oi! Qual o modelo e o ano do seu carro?" com botões "Carro", "Moto" e "Falar com consultor".</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Fluxo</th><th>Começa com</th><th class="num">Etapas</th><th class="num">Iniciados</th><th></th></tr></thead>
                <tbody>
                @foreach ($flows as $flow)
                    <tr @class(['row-off' => ! $flow->active])>
                        <td><strong>{{ $flow->name }}</strong> @unless ($flow->active)<span class="badge muted-badge">Pausado</span>@endunless</td>
                        <td class="small">{{ implode(', ', $flow->keywords ?? []) }}</td>
                        <td class="num">{{ count($flow->steps) }}</td>
                        <td class="num">{{ $flow->uses }}</td>
                        <td>
                            <div class="row-actions">
                                <a href="{{ route('automations.flows.edit', $flow) }}">Editar</a>
                                <form method="POST" action="{{ route('automations.flows.toggle', $flow) }}">@csrf<button class="link" type="submit">{{ $flow->active ? 'Pausar' : 'Ativar' }}</button></form>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif
</section>

<section class="card">
    <h2>Mensagens do fluxo</h2>
    @if ($dms->isEmpty())
        <p class="muted">Nenhuma mensagem enviada ainda.</p>
    @else
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Pessoa</th><th>Recebida</th><th>Fluxo</th><th>Situação</th></tr></thead>
                <tbody>
                @foreach ($dms as $dm)
                    <tr>
                        <td class="small"><strong>{{ '@'.($dm->conversation->username ?? '?') }}</strong></td>
                        <td class="caption small">{{ \Illuminate\Support\Str::limit($dm->incoming_text, 100) }}</td>
                        <td class="small">{{ $dm->flow?->name ?? '–' }} · etapa {{ $dm->step }}</td>
                        <td class="small"><span class="badge {{ $dm->badgeClass() }}">{{ $dm->statusLabel() }}</span>
                            <div class="muted">{{ ($dm->done_at ?? $dm->due_at)?->timezone($tz)->format('d/m H:i') }}</div>
                            @if ($dm->error)<div class="muted">{{ $dm->error }}</div>@endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @include('ideas::_pagination', ['paginator' => $dms])
    @endif
</section>
@endif

@if ($tab === 'ajustes')
@if ($errors->any())
    <div class="alert error" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif
<form method="POST" action="{{ route('automations.settings') }}" class="card form wide">
    @csrf @method('PUT')
    <h2>Ritmo das respostas em comentários</h2>
    <p class="muted small">Cada resposta sai num momento sorteado entre o mínimo e o máximo depois do comentário, e nunca duas no mesmo minuto.</p>
    <div class="field-row">
        <div><label for="reply_min_minutes">Esperar no mínimo (minutos)</label><input id="reply_min_minutes" name="reply_min_minutes" type="number" min="1" value="{{ old('reply_min_minutes', $s->reply_min_minutes) }}"></div>
        <div><label for="reply_max_minutes">No máximo (minutos)</label><input id="reply_max_minutes" name="reply_max_minutes" type="number" min="1" value="{{ old('reply_max_minutes', $s->reply_max_minutes) }}"></div>
    </div>
    <div class="field-row">
        <div><label for="hourly_limit">Até quantas respostas por hora</label><input id="hourly_limit" name="hourly_limit" type="number" min="1" max="60" value="{{ old('hourly_limit', $s->hourly_limit) }}"></div>
        <div><label for="daily_limit">Por dia</label><input id="daily_limit" name="daily_limit" type="number" min="1" max="300" value="{{ old('daily_limit', $s->daily_limit) }}"></div>
    </div>
    <label for="lookback_days">Responder comentários de posts dos últimos (dias)</label>
    <input id="lookback_days" name="lookback_days" type="number" min="1" max="30" value="{{ old('lookback_days', $s->lookback_days) }}">
    <label class="check"><input type="checkbox" name="once_per_user" value="1" @checked(old('once_per_user', $s->once_per_user))> Responder cada pessoa só uma vez por post</label>

    <h2 class="section-gap">Ritmo no Direct</h2>
    <div class="field-row">
        <div><label for="dm_min_seconds">Esperar no mínimo (segundos)</label><input id="dm_min_seconds" name="dm_min_seconds" type="number" min="10" value="{{ old('dm_min_seconds', $s->dm_min_seconds) }}"></div>
        <div><label for="dm_max_seconds">No máximo (segundos)</label><input id="dm_max_seconds" name="dm_max_seconds" type="number" min="10" value="{{ old('dm_max_seconds', $s->dm_max_seconds) }}"></div>
    </div>
    <p class="muted small">O cron roda a cada 5 minutos (ou a cada minuto, se você configurar assim no cron-job.org), então a espera real pode ser um pouco maior.</p>

    <h2 class="section-gap">Horário de silêncio</h2>
    <p class="muted small">Nesse intervalo nada é enviado; o que chegar fica para depois, com alguns minutos aleatórios. Deixe em branco para não ter silêncio.</p>
    <div class="field-row">
        <div><label for="quiet_start">Das (hora)</label>
            <select id="quiet_start" name="quiet_start"><option value="">–</option>@foreach (range(0, 23) as $h)<option value="{{ $h }}" @selected((string) old('quiet_start', $s->quiet_start) === (string) $h)>{{ sprintf('%02d:00', $h) }}</option>@endforeach</select></div>
        <div><label for="quiet_end">Até (hora)</label>
            <select id="quiet_end" name="quiet_end"><option value="">–</option>@foreach (range(0, 23) as $h)<option value="{{ $h }}" @selected((string) old('quiet_end', $s->quiet_end) === (string) $h)>{{ sprintf('%02d:00', $h) }}</option>@endforeach</select></div>
    </div>
    <button type="submit" class="btn">Salvar</button>
</form>
@endif
@endsection
