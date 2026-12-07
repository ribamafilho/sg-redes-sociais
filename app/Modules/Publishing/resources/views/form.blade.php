@extends('layouts.app')
@php
    $editing = $publication->exists;
    $tz = config('app.timezone');
    $selectedType = old('type', $publication->type);
    $mentionsText = old('mentions_text', $editing ? implode(' ', $publication->mentions ?? []) : '');
    $scheduledValue = old('scheduled_at', $publication->scheduled_at?->timezone($tz)->format('Y-m-d\TH:i') ?? now()->addHour()->startOfHour()->format('Y-m-d\TH:i'));
    $when = old('when', $editing ? 'schedule' : 'schedule');
@endphp
@section('title', $editing ? 'Editar publicação' : 'Nova publicação')
@section('content')
<div class="page-head">
    <h1>{{ $editing ? 'Editar publicação' : 'Nova publicação' }}</h1>
    <a href="{{ route('publications.index') }}">Voltar</a>
</div>

@if ($errors->any())
    <div class="alert error" role="alert">
        <strong>Confira os campos:</strong>
        <ul>@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
    </div>
@endif

<form method="POST" enctype="multipart/form-data" class="card form wide"
      action="{{ $editing ? route('publications.update', $publication) : route('publications.store') }}">
    @csrf
    @if ($editing) @method('PUT') @endif

    @if (! $editing)
        @if ($accounts->count() > 1)
            <label for="account">Conta</label>
            <select id="account" name="instagram_account_id">
                @foreach ($accounts as $a)<option value="{{ $a->id }}" @selected(old('instagram_account_id') == $a->id)>{{ '@'.$a->username }}</option>@endforeach
            </select>
        @else
            <input type="hidden" name="instagram_account_id" value="{{ $accounts->first()->id }}">
            <p class="muted">Conta: <strong>{{ '@'.$accounts->first()->username }}</strong></p>
        @endif

        <fieldset>
            <legend>Tipo</legend>
            <div class="choices">
            @foreach (\App\Modules\Publishing\Models\Publication::TYPES as $value => $label)
                <label class="choice"><input type="radio" name="type" value="{{ $value }}" @checked($selectedType === $value)> {{ $label }}</label>
            @endforeach
            </div>
        </fieldset>

        <label for="files">Arquivos</label>
        <input id="files" name="files[]" type="file" multiple required accept="image/jpeg,image/png,image/webp,video/mp4,video/quicktime">
        <p class="muted small" id="files-help">
            Post: 1 foto (proporção de 4:5 a 1,91:1). Carrossel: 2 a 10 fotos ou vídeos, na ordem em que forem escolhidos.
            Reel: 1 vídeo MP4 vertical (9:16). Story: 1 foto ou vídeo vertical (9:16).
            PNG e WebP são convertidos para JPG.
        </p>
    @else
        <p><strong>{{ $publication->typeLabel() }}</strong> · {{ $publication->items->count() }} arquivo(s). Para trocar os arquivos, apague e crie outra publicação.</p>
        <input type="hidden" name="type" value="{{ $publication->type }}">
    @endif

    <div data-show-for="post carousel reel">
        <label for="caption">Legenda</label>
        <textarea id="caption" name="caption" rows="6" maxlength="2200">{{ old('caption', $publication->caption) }}</textarea>
        <p class="muted small"><span id="caption-count">0</span>/2200 caracteres · até 30 hashtags</p>
    </div>

    <div data-show-for="reel">
        <label class="check"><input type="hidden" name="share_to_feed" value="0"><input type="checkbox" name="share_to_feed" value="1" @checked(old('share_to_feed', $publication->share_to_feed ?? true))> Mostrar o reel também no feed</label>
    </div>

    <fieldset data-show-for="post carousel story">
        <legend>Marcar perfis</legend>
        <p class="muted small">No story, os perfis aparecem marcados (menção). Na foto e no carrossel, ficam marcados na imagem. Máximo de 20.</p>
        @if ($lists->isNotEmpty())
            <div class="choices">
            @foreach ($lists as $list)
                <label class="choice" title="{{ '@'.implode(' @', $list->usernames) }}">
                    <input type="checkbox" name="mention_lists[]" value="{{ $list->id }}" @checked(in_array($list->id, old('mention_lists', [])))>
                    {{ $list->name }} <span class="muted">({{ count($list->usernames) }})</span>
                </label>
            @endforeach
            </div>
        @else
            <p class="muted small">Dica: crie <a href="{{ route('publications.lists.index') }}">listas de menções</a> para marcar vários perfis de uma vez.</p>
        @endif
        <label for="mentions_text">Outros perfis</label>
        <textarea id="mentions_text" name="mentions_text" rows="2" placeholder="@perfil1 @perfil2">{{ $mentionsText }}</textarea>
    </fieldset>

    <fieldset>
        <legend>Quando publicar</legend>
        <div class="choices">
            <label class="choice"><input type="radio" name="when" value="schedule" @checked($when === 'schedule')> Agendar</label>
            <label class="choice"><input type="radio" name="when" value="now" @checked($when === 'now')> Publicar agora</label>
        </div>
        <label for="scheduled_at">Data e hora (horário de Brasília)</label>
        <input id="scheduled_at" name="scheduled_at" type="datetime-local" value="{{ $scheduledValue }}">
        <p class="muted small">O cron roda a cada 5 minutos, então a publicação pode sair até 5 minutos depois do horário.</p>
    </fieldset>

    <button type="submit" class="btn">{{ $editing ? 'Salvar' : 'Agendar publicação' }}</button>
</form>

<script>
(function () {
    const form = document.querySelector('form.form');
    const typeInputs = form.querySelectorAll('input[name=type]');
    const currentType = () => (form.querySelector('input[name=type]:checked') || form.querySelector('input[name=type]')).value;
    const sync = () => {
        const t = currentType();
        form.querySelectorAll('[data-show-for]').forEach(el => {
            el.hidden = !el.dataset.showFor.split(' ').includes(t);
        });
        const files = document.getElementById('files');
        if (files) files.multiple = t === 'carousel';
    };
    typeInputs.forEach(i => i.addEventListener('change', sync));
    const caption = document.getElementById('caption');
    const count = document.getElementById('caption-count');
    const updateCount = () => { count.textContent = caption.value.length; };
    caption.addEventListener('input', updateCount);
    const when = () => form.querySelector('input[name=when]:checked').value;
    form.querySelectorAll('input[name=when]').forEach(i => i.addEventListener('change', () => {
        document.getElementById('scheduled_at').disabled = when() === 'now';
    }));
    document.getElementById('scheduled_at').disabled = when() === 'now';
    sync(); updateCount();
})();
</script>
@endsection
