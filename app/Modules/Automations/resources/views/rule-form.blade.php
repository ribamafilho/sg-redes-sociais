@extends('layouts.app')
@section('title', $rule->exists ? 'Editar regra' : 'Nova regra')
@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow"><a href="{{ route('automations.index') }}">Automações</a></div>
        <h1>{{ $rule->exists ? 'Editar regra' : 'Nova regra de comentário' }}</h1>
        <p class="muted">Quando um comentário novo tiver uma das palavras, a automação responde com uma das variações, sorteada.</p>
    </div>
</div>

@if ($errors->any())
    <div class="alert error" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<form method="POST" action="{{ $rule->exists ? route('automations.rules.update', $rule) : route('automations.rules.store') }}" class="card form wide">
    @csrf @if ($rule->exists) @method('PUT') @endif
    <label for="name">Nome da regra</label>
    <input id="name" name="name" type="text" required maxlength="80" value="{{ old('name', $rule->name) }}" placeholder="Ex.: Pedido de cotação">

    <label for="keywords">Quando o comentário tiver</label>
    <input id="keywords" name="keywords" type="text" value="{{ old('keywords', implode(', ', $rule->keywords ?? [])) }}" placeholder="valor, preço, cotação, quanto custa">
    <p class="muted small">Separe por vírgula. Acentos e maiúsculas não importam. Deixe em branco para valer para qualquer comentário (use com respostas bem genéricas, como um agradecimento).</p>

    <label for="replies">Respostas no comentário (uma por linha)</label>
    <textarea id="replies" name="replies" rows="5" placeholder="Oi {nome}! Te chamei no Direct 😉&#10;{nome}, acabei de te mandar os detalhes por mensagem!&#10;Te respondi no Direct, {nome} 🙌">{{ old('replies', implode("\n", $rule->replies ?? [])) }}</textarea>
    <p class="muted small">Escreva de 3 a 5 jeitos diferentes: a automação sorteia um e evita repetir o anterior. <code>{nome}</code> vira o @ da pessoa.</p>

    <label for="private_reply">Mensagem no Direct (opcional)</label>
    <textarea id="private_reply" name="private_reply" rows="3" placeholder="Oi {nome}! Vi seu comentário. Me conta o modelo e o ano do seu carro que eu te passo a cotação.">{{ old('private_reply', $rule->private_reply) }}</textarea>
    <p class="muted small">Enviada como resposta privada ao comentário (uma por comentário, até 7 dias depois). Exige a permissão de mensagens e, para qualquer pessoa, o Acesso Avançado da Meta.</p>

    <label class="check"><input type="checkbox" name="hide" value="1" @checked(old('hide', $rule->hide))> Ocultar o comentário (bom para spam e golpes; quem comentou continua vendo)</label>

    <label for="position">Ordem</label>
    <input id="position" name="position" type="number" min="0" max="999" value="{{ old('position', $rule->position) }}" style="max-width: 8rem">

    <label class="check"><input type="checkbox" name="active" value="1" @checked(old('active', $rule->active))> Regra ativa</label>

    <div class="row-actions">
        <button type="submit" class="btn">Salvar regra</button>
        <a href="{{ route('automations.index') }}">Cancelar</a>
    </div>
</form>
@if ($rule->exists)
    <form method="POST" action="{{ route('automations.rules.destroy', $rule) }}" onsubmit="return confirm('Apagar a regra {{ $rule->name }}?')" class="danger-zone">
        @csrf @method('DELETE')<button class="link danger" type="submit">Apagar regra</button>
    </form>
@endif
@endsection
