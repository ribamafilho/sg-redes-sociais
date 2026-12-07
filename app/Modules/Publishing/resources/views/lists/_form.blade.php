<form method="POST" action="{{ $action }}" class="form">
    @csrf
    @if ($method !== 'POST') @method($method) @endif
    <label for="name">Nome da lista</label>
    <input id="name" name="name" type="text" maxlength="80" required value="{{ old('name', $list?->name) }}" placeholder="Ex.: Parceiros">
    @error('name')<p class="field-error">{{ $message }}</p>@enderror

    <label for="usernames">Perfis (separe por espaço, vírgula ou linha)</label>
    <textarea id="usernames" name="usernames" rows="3" required placeholder="@parceiro1 @parceiro2">{{ old('usernames', $list ? '@'.implode(' @', $list->usernames) : '') }}</textarea>
    @error('usernames')<p class="field-error">{{ $message }}</p>@enderror

    <button class="btn" type="submit">{{ $button }}</button>
</form>
