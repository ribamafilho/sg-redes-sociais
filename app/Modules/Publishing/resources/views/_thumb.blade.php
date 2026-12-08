@php $preview = $p->preview(); @endphp
<div @class(['pub-thumb', 'story' => in_array($p->type, ['story', 'reel'])])>
    @if ($preview && $preview['video'])
        <video src="{{ $preview['url'] }}#t=0.5" preload="metadata" muted playsinline aria-hidden="true"></video>
    @elseif ($preview)
        <img src="{{ $preview['url'] }}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">
    @endif
    @if ($p->items->count() > 1)<span class="pub-count">{{ $p->items->count() }}</span>@endif
    @if ($preview && $preview['video'])<span class="pub-play" aria-hidden="true">▶</span>@endif
</div>
