@extends('layouts.app')
@section('title', 'Sistema')
@php $tz = config('app.timezone'); $cronOk = $heartbeat && $heartbeat->gt(now()->subMinutes(20)); @endphp
@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Robustez</div>
        <h1>Sistema</h1>
        <p class="muted">Saúde do sistema, alertas, histórico do que foi feito automaticamente e backups.</p>
    </div>
</div>

<div class="health-grid">
    <div class="health-item">
        <div class="label">Cron</div>
        <div class="value {{ $cronOk ? 'ok' : 'bad' }}">{{ $cronOk ? 'Funcionando' : ($heartbeat ? 'Parado' : 'Nunca rodou') }}</div>
        <div class="muted small">{{ $heartbeat ? 'Última chamada '.$heartbeat->diffForHumans() : 'Configure o cron-job.org' }}</div>
    </div>
    <div class="health-item">
        <div class="label">Conexão com a Meta</div>
        @php $bad = $accounts->where('status', '!=', 'active'); @endphp
        <div class="value {{ $bad->isEmpty() ? 'ok' : 'bad' }}">{{ $bad->isEmpty() ? 'Conectada' : 'Reconectar' }}</div>
        <div class="muted small">{{ $accounts->map(fn ($a) => '@'.$a->username)->implode(', ') ?: 'Nenhuma conta' }}</div>
    </div>
    <div class="health-item">
        <div class="label">Uso da API da Meta</div>
        <div class="value {{ $usage >= \App\Support\Meta\MetaUsage::AUTOMATION_LIMIT ? 'bad' : ($usage >= 50 ? 'warn-text' : 'ok') }}">{{ $usage }}%</div>
        <div class="muted small">Automações pausam sozinhas a partir de {{ \App\Support\Meta\MetaUsage::AUTOMATION_LIMIT }}%</div>
    </div>
    <div class="health-item">
        <div class="label">Último backup</div>
        <div class="value {{ $backups->isNotEmpty() && $backups[0]['at']->gt(now()->subHours(50)) ? 'ok' : 'bad' }}">{{ $backups->isNotEmpty() ? $backups[0]['at']->format('d/m H:i') : 'Nenhum' }}</div>
        <div class="muted small">Automático todo dia de madrugada</div>
    </div>
</div>

<section class="card">
    <h2>Alertas abertos <span class="muted">({{ $alerts->count() }})</span></h2>
    @forelse ($alerts as $alert)
        <div class="alert-row">
            <span @class(['alert-dot', 'critical' => $alert->level === 'critical'])></span>
            <div class="grow">
                <strong>{{ $alert->title }}</strong>
                <div class="small">{{ $alert->message }}</div>
                <div class="muted small">{{ $alert->occurrences > 1 ? $alert->occurrences.' vezes · ' : '' }}última {{ $alert->last_seen_at->timezone($tz)->format('d/m H:i') }}</div>
            </div>
            <form method="POST" action="{{ route('system.alerts.resolve', $alert) }}">@csrf<button class="btn secondary small" type="submit">Resolvido</button></form>
        </div>
    @empty
        <p class="muted">Nenhum problema no momento.</p>
    @endforelse
    <p class="muted small">
        @if ($alertEmail && $mailReady)
            Alertas também vão para {{ $alertEmail }} (no máximo 1 e-mail a cada 6 horas por problema).
        @else
            Para receber alertas por e-mail, preencha ALERT_EMAIL e o envio de e-mail (MAIL_*) no .env do servidor.
        @endif
    </p>
</section>

<section class="card">
    <div class="section-head">
        <h2>Histórico de ações</h2>
        <form method="GET" class="inline">
            <select name="modulo" onchange="this.form.submit()" aria-label="Filtrar por módulo">
                <option value="">Todos os módulos</option>
                @foreach ($modules as $m)<option value="{{ $m }}" @selected($module === $m)>{{ ucfirst($m) }}</option>@endforeach
            </select>
        </form>
    </div>
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th>Quando</th><th>Módulo</th><th>O que aconteceu</th></tr></thead>
            <tbody>
            @forelse ($activity as $log)
                <tr>
                    <td class="small" style="white-space: nowrap">{{ $log->created_at->timezone($tz)->format('d/m/Y H:i') }}</td>
                    <td><span class="type-pill">{{ ucfirst($log->module) }}</span></td>
                    <td class="small">{{ $log->description }}</td>
                </tr>
            @empty
                <tr><td colspan="3" class="muted">Nada registrado ainda.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $activity->links('ideas::_pagination') }}
</section>

<div class="grid-2">
    <section class="card">
        <div class="section-head">
            <h2>Backups</h2>
            <form method="POST" action="{{ route('system.backup') }}">@csrf<button class="btn secondary small" type="submit">Fazer backup agora</button></form>
        </div>
        <p class="muted small">Cada backup é uma cópia do <strong>banco de dados</strong>: contas, agendamentos e publicações, listas de menções, métricas, concorrentes, hashtags, ideias, regras de automação, alertas e histórico. As mídias enviadas (fotos e vídeos) não entram: elas ficam em <code>public/midia</code> no servidor.</p>
        @forelse ($backups as $b)
            <details class="backup-row">
                <summary><strong>{{ $b['at']->format('d/m/Y H:i') }}</strong> <span class="muted">· {{ $b['size'] }}</span></summary>
                <div class="backup-actions">
                    <a class="btn secondary small" href="{{ route('system.backup.download', $b['name']) }}">Baixar</a>
                    <form method="POST" action="{{ route('system.backup.recover', $b['name']) }}">@csrf
                        <button class="btn secondary small" type="submit" title="Traz de volta agendamentos, publicações e métricas de uma conta que foi desconectada e conectada de novo. Não apaga nada.">Recuperar agendamentos apagados</button>
                    </form>
                    <form method="POST" action="{{ route('system.backup.restore', $b['name']) }}" class="restore-form" onsubmit="return confirm('Voltar TODO o sistema para {{ $b['at']->format('d/m/Y H:i') }}? O que foi feito depois disso será desfeito (antes, uma cópia do estado atual é salva).')">@csrf
                        <label class="small" for="conf-{{ $loop->index }}">Voltar o sistema inteiro para este momento: digite <strong>RESTAURAR</strong></label>
                        <div class="inline-form">
                            <input id="conf-{{ $loop->index }}" name="confirmacao" type="text" autocomplete="off" required>
                            <button class="btn danger small" type="submit">Restaurar</button>
                        </div>
                    </form>
                </div>
            </details>
        @empty
            <p class="muted">Nenhum backup ainda.</p>
        @endforelse
        @error('confirmacao')<p class="field-error small">{{ $message }}</p>@enderror
        <form method="POST" action="{{ route('system.backup.upload') }}" enctype="multipart/form-data" class="upload-backup">@csrf
            <label class="small" for="arquivo">Enviar um backup baixado antes (para restaurar num servidor novo, por exemplo)</label>
            <div class="inline-form"><input id="arquivo" name="arquivo" type="file" accept=".gz" required><button class="btn secondary small" type="submit">Enviar</button></div>
            @error('arquivo')<p class="field-error small">{{ $message }}</p>@enderror
        </form>
        <p class="muted small">Feito todo dia de madrugada e guardado por {{ config('system.backup_days') }} dias. Baixe um de vez em quando para guardar fora do servidor.</p>
    </section>
    <section class="card">
        <h2>Tarefas automáticas</h2>
        <div class="table-wrap">
            <table class="table">
                <thead><tr><th>Tarefa</th><th>Intervalo</th><th>Última vez</th></tr></thead>
                <tbody>
                @foreach ($tasks as $t)
                    <tr>
                        <td class="small">{{ $t['task']->name }}</td>
                        <td class="small">{{ $t['task']->everyMinutes >= 1440 ? 'diária' : ($t['task']->everyMinutes >= 60 ? 'a cada '.($t['task']->everyMinutes / 60).'h' : 'a cada '.$t['task']->everyMinutes.' min') }}</td>
                        <td class="small">{{ $t['last']?->timezone($tz)->format('d/m H:i') ?? '–' }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </section>
</div>
@endsection
