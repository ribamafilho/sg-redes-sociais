@extends('layouts.app')
@section('title', 'Publicações')
@php
    $badge = fn ($p) => match ($p->status) {
        'published' => 'ok', 'failed' => 'danger', 'cancelled' => 'muted-badge', default => 'warn',
    };
    $tz = config('app.timezone');
@endphp
@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Conteúdo</div>
        <h1>Publicações</h1>
        <p class="muted">Posts, carrosséis, reels e stories agendados ou publicados pelo sistema.</p>
    </div>
    <div class="actions">
        <a class="btn secondary" href="{{ route('publications.lists.index') }}">Listas de menções</a>
        <a class="btn" href="{{ route('publications.create') }}">Nova publicação</a>
    </div>
</div>

<section class="card">
    <h2>Agendadas e pendentes <span class="muted">({{ $upcoming->count() }})</span></h2>
    @if ($upcoming->isEmpty())
        <p class="muted">Nada agendado. Clique em “Nova publicação”.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th></th><th>Quando</th><th>Tipo</th><th>Conteúdo</th><th>Menções</th><th>Situação</th><th></th></tr></thead>
            <tbody>
            @foreach ($upcoming as $p)
                <tr>
                    <td class="thumb-cell">@include('publishing::_thumb')</td>
                    <td>{{ $p->scheduled_at->timezone($tz)->format('d/m/Y H:i') }}</td>
                    <td><span class="type-pill">{{ $p->typeLabel() }}</span><br><span class="muted small">{{ $p->items->count() }} arquivo(s)</span></td>
                    <td class="caption">{{ \Illuminate\Support\Str::limit($p->caption ?: '(sem legenda)', 80) }}
                        @if ($p->collaborators)<br><span class="muted small">Collab: {{ '@'.implode(' @', $p->collaborators) }}</span>@endif
                        @if ($p->location_name)<br><span class="muted small">Local: {{ $p->location_name }}</span>@endif
                        @if ($p->cover_path)<br><span class="muted small">Com capa personalizada</span>@endif
                        @if ($p->trial_graduation)<br><span class="muted small">Reel de teste</span>@endif
                    </td>
                    <td class="small">{{ $p->mentions ? '@'.implode(' @', $p->mentions) : '–' }}</td>
                    <td>
                        <span class="badge {{ $badge($p) }}">{{ $p->statusLabel() }}</span>
                        @if ($p->error)<br><span class="small field-error">{{ $p->error }}</span>@endif
                    </td>
                    <td class="row-actions">
                        @if ($p->isEditable())
                            <a href="{{ route('publications.edit', $p) }}">Editar</a>
                        @endif
                        @if ($p->status === 'failed')
                            <form method="POST" action="{{ route('publications.retry', $p) }}">@csrf<button class="link" type="submit">Tentar de novo</button></form>
                        @endif
                        @if ($p->status === 'scheduled')
                            <form method="POST" action="{{ route('publications.cancel', $p) }}" onsubmit="return confirm('Cancelar esta publicação?')">@csrf<button class="link danger" type="submit">Cancelar</button></form>
                        @endif
                        @if (in_array($p->status, ['failed', 'cancelled']))
                            <form method="POST" action="{{ route('publications.destroy', $p) }}" onsubmit="return confirm('Apagar esta publicação e os arquivos?')">@csrf @method('DELETE')<button class="link danger" type="submit">Apagar</button></form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>

<section class="card">
    <h2>Recentes</h2>
    @if ($recent->isEmpty())
        <p class="muted">Nenhuma publicação concluída ainda.</p>
    @else
    <div class="table-wrap">
        <table class="table">
            <thead><tr><th></th><th>Quando</th><th>Tipo</th><th>Conteúdo</th><th>Situação</th></tr></thead>
            <tbody>
            @foreach ($recent as $p)
                <tr>
                    <td class="thumb-cell">@include('publishing::_thumb')</td>
                    <td>{{ ($p->published_at ?? $p->scheduled_at)->timezone($tz)->format('d/m/Y H:i') }}</td>
                    <td><span class="type-pill">{{ $p->typeLabel() }}</span></td>
                    <td class="caption">
                        @if ($p->permalink)
                            <a href="{{ $p->permalink }}" target="_blank" rel="noopener">{{ \Illuminate\Support\Str::limit($p->caption ?: 'Ver no Instagram', 80) }}</a>
                        @else
                            {{ \Illuminate\Support\Str::limit($p->caption ?: '(sem legenda)', 80) }}
                        @endif
                    </td>
                    <td>
                        <span class="badge {{ $badge($p) }}">{{ $p->statusLabel() }}</span>
                        @if ($p->skipped_mentions)<br><span class="small muted">Não marcados (perfil não encontrado): {{ '@'.implode(' @', $p->skipped_mentions) }}</span>@endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </div>
    @endif
</section>
@endsection
