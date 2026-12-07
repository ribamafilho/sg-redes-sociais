<article class="idea-card">
    <div class="idea-top">
        <span class="type-pill">{{ $idea->formatLabel() }}</span>
        <span @class(['badge', 'ok' => $idea->status === 'done', 'warn' => $idea->status === 'approved', 'muted-badge' => in_array($idea->status, ['new', 'discarded'])])>{{ $idea->statusLabel() }}</span>
    </div>
    <h3><a href="{{ route('ideas.show', $idea) }}">{{ $idea->title }}</a></h3>
    <p class="idea-hook"><span class="eyebrow-inline">Gancho</span> {{ $idea->hook }}</p>
    @if ($idea->why)<p class="muted small">{{ \Illuminate\Support\Str::limit($idea->why, 160) }}</p>@endif
    @if (! empty($idea->inspirations))
        <div class="idea-refs">
            <span class="muted small">Inspirado em:</span>
            @foreach ($idea->inspirations as $ref)
                @if ($ref['url'])<a class="ref-chip" href="{{ $ref['url'] }}" target="_blank" rel="noopener">{{ $ref['label'] }}</a>@else<span class="ref-chip">{{ $ref['label'] }}</span>@endif
            @endforeach
        </div>
    @endif
    <div class="idea-actions">
        <a class="btn small" href="{{ route('ideas.show', $idea) }}">Ver roteiro</a>
        <span class="muted small">{{ $idea->created_at->timezone(config('app.timezone'))->format('d/m H:i') }}</span>
    </div>
</article>
