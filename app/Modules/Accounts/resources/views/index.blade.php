@extends('layouts.app')
@section('title', 'Contas')
@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Configurações</div>
        <h1>Contas do Instagram</h1>
    </div>
    @if ($configured)
        <form method="POST" action="{{ route('accounts.connect') }}">
            @csrf
            <button class="btn" type="submit">{{ $accounts->isEmpty() ? 'Conectar conta' : 'Conectar ou reconectar' }}</button>
        </form>
    @endif
</div>

@unless ($configured)
    <div class="alert error">O app da Meta ainda não foi configurado. Preencha <code>META_APP_ID</code> e <code>META_APP_SECRET</code> no arquivo <code>.env</code>.</div>
@endunless

@if ($accounts->isEmpty())
    <section class="card empty">
        <p>Nenhuma conta conectada ainda.</p>
        <p class="muted">A conta precisa ser Profissional (Empresa ou Criador) e estar vinculada a uma Página do Facebook.</p>
    </section>
@else
    <section class="card">
        <table class="table">
            <thead><tr><th>Conta</th><th>Página</th><th class="num">Seguidores</th><th>Situação</th><th>Última coleta</th><th></th></tr></thead>
            <tbody>
            @foreach ($accounts as $account)
                <tr>
                    <td><strong>{{ '@'.$account->username }}</strong><br><span class="muted">{{ $account->name }}</span></td>
                    <td>{{ $account->page_name }}</td>
                    <td class="num">{{ number_format($account->followers_count ?? 0, 0, ',', '.') }}</td>
                    <td>
                        @if ($account->status === 'active')
                            <span class="badge ok">Ativa</span>
                        @elseif ($account->status === 'disconnected')
                            <span class="badge muted-badge">Desconectada</span>
                        @else
                            <span class="badge warn" title="{{ $account->last_error }}">Reconectar</span>
                        @endif
                    </td>
                    <td>{{ $account->last_synced_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') ?? 'Nunca' }}</td>
                    <td>
                        @if ($account->status !== 'disconnected')
                        <form method="POST" action="{{ route('accounts.destroy', $account) }}" onsubmit="return confirm('Desconectar esta conta? Publicações agendadas e automações ficam pausadas até você conectar de novo. Nada é apagado.')">
                            @csrf @method('DELETE')
                            <button class="link danger" type="submit">Desconectar</button>
                        </form>
                        @endif
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    </section>
@endif
@endsection
