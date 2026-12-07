@extends('layouts.app')
@section('title', 'Listas de menções')
@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow">Conteúdo</div>
        <h1>Listas de menções</h1>
        <p class="muted">Grupos de perfis prontos para marcar em stories e posts.</p>
    </div>
    <a href="{{ route('publications.index') }}">Voltar para publicações</a>
</div>

<section class="card">
    <h2>Nova lista</h2>
    @include('publishing::lists._form', ['list' => null, 'action' => route('publications.lists.store'), 'method' => 'POST', 'button' => 'Criar lista'])
</section>

<section class="card">
    <h2>Listas <span class="muted">({{ $lists->count() }})</span></h2>
    @if ($lists->isEmpty())
        <p class="muted">Nenhuma lista ainda.</p>
    @else
        <table class="table">
            <thead><tr><th>Nome</th><th>Perfis</th><th></th></tr></thead>
            <tbody>
            @foreach ($lists as $list)
                <tr>
                    <td><strong>{{ $list->name }}</strong></td>
                    <td class="small">{{ '@'.implode(' @', $list->usernames) }}</td>
                    <td class="row-actions">
                        <a href="{{ route('publications.lists.edit', $list) }}">Editar</a>
                        <form method="POST" action="{{ route('publications.lists.destroy', $list) }}" onsubmit="return confirm('Apagar esta lista?')">@csrf @method('DELETE')<button class="link danger" type="submit">Apagar</button></form>
                    </td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif
</section>
@endsection
