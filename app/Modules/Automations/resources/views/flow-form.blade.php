@extends('layouts.app')
@section('title', $flow->exists ? 'Editar fluxo' : 'Novo fluxo')
@php
    use App\Modules\Automations\Models\DmFlow;
    $steps = old('steps', $flow->steps ?? []);
    $total = min(DmFlow::MAX_STEPS, max(3, count($steps) + 2));
@endphp
@section('content')
<div class="page-head">
    <div>
        <div class="eyebrow"><a href="{{ route('automations.index', ['aba' => 'direct']) }}">Automações</a></div>
        <h1>{{ $flow->exists ? 'Editar fluxo' : 'Novo fluxo do Direct' }}</h1>
        <p class="muted">A primeira etapa é enviada quando a mensagem da pessoa tiver uma das palavras. Os botões levam para outras etapas.</p>
    </div>
</div>

@if ($errors->any())
    <div class="alert error" role="alert"><ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul></div>
@endif

<form method="POST" action="{{ $flow->exists ? route('automations.flows.update', $flow) : route('automations.flows.store') }}" class="card form wide">
    @csrf @if ($flow->exists) @method('PUT') @endif
    <label for="name">Nome do fluxo</label>
    <input id="name" name="name" type="text" required maxlength="80" value="{{ old('name', $flow->name) }}" placeholder="Ex.: Cotação">

    <label for="keywords">Começa quando a mensagem tiver</label>
    <input id="keywords" name="keywords" type="text" required value="{{ old('keywords', implode(', ', $flow->keywords ?? [])) }}" placeholder="cotação, quero cotar, valor">

    @for ($i = 0; $i < $total; $i++)
        @php $step = $steps[$i] ?? ['text' => '', 'options' => []]; $empty = trim($step['text'] ?? '') === ''; @endphp
        <fieldset class="flow-step" @if ($empty && $i > 0) data-empty @endif>
            <legend>Etapa {{ $i + 1 }} @if ($i === 0)<span class="muted small">(primeira mensagem)</span>@elseif ($empty)<span class="muted small">(opcional)</span>@endif</legend>
            <textarea name="steps[{{ $i }}][text]" rows="3" aria-label="Mensagem da etapa {{ $i + 1 }}" placeholder="{{ $i === 0 ? 'Oi {nome}! Que bom falar com você. O que você quer proteger?' : 'Mensagem desta etapa' }}">{{ $step['text'] ?? '' }}</textarea>
            <div class="flow-options">
                @for ($o = 0; $o < DmFlow::MAX_OPTIONS; $o++)
                    @php $opt = $step['options'][$o] ?? ['label' => '', 'next' => 0]; @endphp
                    <div class="flow-option">
                        <input type="text" name="steps[{{ $i }}][options][{{ $o }}][label]" maxlength="{{ DmFlow::LABEL_MAX }}" value="{{ $opt['label'] ?? '' }}" placeholder="Botão {{ $o + 1 }}" aria-label="Botão {{ $o + 1 }} da etapa {{ $i + 1 }}">
                        <select name="steps[{{ $i }}][options][{{ $o }}][next]" aria-label="Destino do botão {{ $o + 1 }}">
                            <option value="0">encerra o fluxo</option>
                            @for ($n = 1; $n <= DmFlow::MAX_STEPS; $n++)<option value="{{ $n }}" @selected((int) ($opt['next'] ?? 0) === $n)>vai para a etapa {{ $n }}</option>@endfor
                        </select>
                    </div>
                @endfor
            </div>
        </fieldset>
    @endfor
    <p class="muted small">Botões têm até {{ DmFlow::LABEL_MAX }} caracteres. Se a pessoa digitar o mesmo texto do botão, também vale. Etapa sem botões encerra o fluxo; depois disso a conversa fica com a equipe. Salve para ganhar mais etapas vazias (até {{ DmFlow::MAX_STEPS }}).</p>

    <label class="check"><input type="checkbox" name="active" value="1" @checked(old('active', $flow->active))> Fluxo ativo</label>
    <div class="row-actions">
        <button type="submit" class="btn">Salvar fluxo</button>
        <a href="{{ route('automations.index', ['aba' => 'direct']) }}">Cancelar</a>
    </div>
</form>
@if ($flow->exists)
    <form method="POST" action="{{ route('automations.flows.destroy', $flow) }}" onsubmit="return confirm('Apagar o fluxo {{ $flow->name }}?')" class="danger-zone">
        @csrf @method('DELETE')<button class="link danger" type="submit">Apagar fluxo</button>
    </form>
@endif
@endsection
