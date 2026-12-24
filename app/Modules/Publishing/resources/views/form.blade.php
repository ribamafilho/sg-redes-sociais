@extends('layouts.app')
@php
    $editing = $publication->exists;
    $tz = config('app.timezone');
    $selectedType = old('type', $publication->type);
    $mentionsText = old('mentions_text', $editing ? implode(' ', $publication->mentions ?? []) : '');
    $scheduledValue = old('scheduled_at', $publication->scheduled_at?->timezone($tz)->format('Y-m-d\TH:i') ?? now()->addHour()->startOfHour()->format('Y-m-d\TH:i'));
    $when = old('when', $editing ? 'schedule' : 'schedule');
    $collabText = old('collaborators_text', $editing ? implode(' ', array_map(fn ($u) => '@'.$u, $publication->collaborators ?? [])) : '');
    $videoUrl = $editing && $publication->type === 'reel' ? $publication->items->first()?->url() : null;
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
      @unless ($editing) data-chunk-upload="{{ route('publications.upload') }}" @endunless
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
            PNG e WebP são convertidos para JPG. Limite da Meta: reel até 300 MB e 15 min; vídeo de story até 100 MB e 60 s.
            Reel ou story acima do limite é comprimido aqui mesmo no navegador antes do envio, com a maior qualidade que cabe no limite (funciona no Chrome, Edge e Safari atualizados).
            No carrossel, ou se o navegador não conseguir comprimir, exporte em 1080x1920, 30 fps, H.264 (no CapCut: resolução 1080p, taxa de bits "recomendada").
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
        <div class="trial-box">
            <label class="check"><input type="hidden" name="trial" value="0"><input type="checkbox" name="trial" value="1" id="trial" @checked(old('trial', (bool) $publication->trial_graduation))> <strong>Reel de teste</strong>: mostrar primeiro só para quem não me segue</label>
            <div id="trial-options" class="trial-options">
                <label for="trial_graduation">Depois do teste, ir para o perfil e para os seguidores:</label>
                <select id="trial_graduation" name="trial_graduation">
                    @foreach (\App\Modules\Publishing\Models\Publication::TRIAL_GRADUATIONS as $k => $label)
                        <option value="{{ $k }}" @selected(old('trial_graduation', $publication->trial_graduation ?? 'MANUAL') === $k)>{{ $label }}</option>
                    @endforeach
                </select>
                <p class="muted small">Bom para testar um gancho ou formato novo sem afetar seus seguidores. Os números do teste aparecem no app do Instagram.</p>
            </div>
        </div>
    </div>

    <fieldset data-show-for="reel" class="cover-editor" id="cover-editor" data-video-url="{{ $videoUrl }}">
        <legend>Capa do reel</legend>
        <p class="muted small">Envie uma imagem ou escolha um quadro do vídeo. Arraste para enquadrar e use o zoom. A área tracejada é o que aparece na grade do perfil.</p>
        <div class="cover-layout">
            <div class="cover-stage" id="cover-stage" aria-label="Pré-visualização da capa">
                <canvas id="cover-canvas" width="216" height="384"></canvas>
                <div class="cover-grid-mark" aria-hidden="true"><span>Grade do perfil</span></div>
                <div class="cover-empty" id="cover-empty">
                    @if ($publication->cover_path)
                        <img src="{{ $publication->coverUrl() }}" alt="Capa atual">
                    @else
                        Sem capa: o Instagram usa o primeiro quadro do vídeo.
                    @endif
                </div>
            </div>
            <div class="cover-controls">
                <label for="cover-source">Imagem da capa</label>
                <input id="cover-source" type="file" accept="image/jpeg,image/png,image/webp">

                <div class="cover-frame">
                    <label for="cover-time">Ou use um quadro do vídeo</label>
                    <video id="cover-video" muted playsinline preload="metadata" crossorigin="anonymous"></video>
                    <input id="cover-time" type="range" min="0" max="0" step="0.1" value="0" disabled>
                    <button type="button" class="btn secondary small" id="cover-use-frame" disabled>Usar este quadro</button>
                    <p class="muted small" id="cover-video-help">Escolha o vídeo do reel acima para ver os quadros.</p>
                </div>

                <div id="cover-adjust" hidden>
                    <label for="cover-zoom">Zoom</label>
                    <input id="cover-zoom" type="range" min="1" max="3" step="0.01" value="1">
                    <button type="button" class="link" id="cover-reset">Centralizar</button>
                </div>

                @if ($publication->cover_path)
                    <label class="check"><input type="checkbox" name="remove_cover" value="1"> Remover a capa atual</label>
                @endif
                <input type="file" name="cover" id="cover" hidden>
            </div>
        </div>
    </fieldset>

    <fieldset data-show-for="post carousel reel">
        <legend>Colaboração e local</legend>
        <label for="collaborators_text">Colaboradores (collab)</label>
        <input id="collaborators_text" name="collaborators_text" type="text" maxlength="200" placeholder="@parceiro1 @parceiro2" value="{{ $collabText }}">
        <p class="muted small">Até 3 perfis. Cada um recebe um convite no Instagram e, quando aceita, a publicação aparece no perfil dele também.</p>

        <label for="location-search">Localização</label>
        <div class="location-picker" id="location-picker" data-url="{{ route('publications.locations') }}">
            <input type="hidden" name="location_id" id="location_id" value="{{ old('location_id', $publication->location_id) }}">
            <input type="hidden" name="location_name" id="location_name" value="{{ old('location_name', $publication->location_name) }}">
            <div class="location-chosen" id="location-chosen" @if (! old('location_id', $publication->location_id)) hidden @endif>
                <span id="location-chosen-name">{{ old('location_name', $publication->location_name) }}</span>
                <button type="button" class="link danger" id="location-clear">Remover</button>
            </div>
            <div class="location-search-row">
                <input id="location-search" type="text" placeholder="Nome do local ou link da página no Facebook" autocomplete="off">
                <button type="button" class="btn secondary" id="location-go">Buscar</button>
            </div>
            <p class="muted small" id="location-msg">O local precisa ser uma página do Facebook com endereço (ex.: a página da sua loja).</p>
            <ul class="location-results" id="location-results"></ul>
        </div>
    </fieldset>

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

<script src="{{ asset('js/cover-editor.js') }}?v=2"></script>
<script src="{{ asset('js/video-compress.js') }}?v=1"></script>
<script src="{{ asset('js/chunk-upload.js') }}?v=4"></script>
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
        document.dispatchEvent(new CustomEvent('publication-type', { detail: t }));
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
    const trial = document.getElementById('trial');
    const trialOpts = () => { document.getElementById('trial-options').hidden = !trial.checked; };
    trial.addEventListener('change', trialOpts); trialOpts();
    sync(); updateCount();
})();
</script>
@endsection
