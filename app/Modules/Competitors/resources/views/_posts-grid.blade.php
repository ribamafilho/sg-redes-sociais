{{-- Grade de posts com números. Cada post precisa da relação competitor. --}}
@php $n = fn ($v) => $v === null ? '–' : number_format($v, 0, ',', '.'); @endphp
<div class="post-grid">
@foreach ($posts as $post)
    @php $followers = (int) $post->competitor->followers_count; @endphp
    <a class="post-card" href="{{ $post->permalink }}" target="_blank" rel="noopener">
        <div class="post-thumb">
            @if ($post->thumb())
                <img src="{{ $post->thumb() }}" alt="" loading="lazy" referrerpolicy="no-referrer" onerror="this.remove()">
            @endif
            <span class="type-pill">{{ ucfirst($post->format()) }}</span>
        </div>
        <div class="post-body">
            @if (! empty($showOwner))<div class="post-owner">{{ '@'.$post->competitor->username }}</div>@endif
            <div class="post-stats">
                <span><strong>{{ $n($post->like_count) }}</strong> curtidas</span>
                <span><strong>{{ $n($post->comments_count) }}</strong> coment.</span>
                @if ($post->view_count !== null)<span><strong>{{ $n($post->view_count) }}</strong> views</span>@endif
            </div>
            @if ($followers)
                <div class="post-eng">{{ number_format($post->interactions() / $followers * 100, 2, ',', '.') }}% de engajamento</div>
            @endif
            <p class="post-caption">{{ \Illuminate\Support\Str::limit($post->caption ?: '(sem legenda)', 90) }}</p>
            <div class="muted small">{{ $post->posted_at?->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</div>
        </div>
    </a>
@endforeach
</div>
