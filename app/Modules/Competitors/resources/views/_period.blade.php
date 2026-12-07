<div class="period-tabs" role="group" aria-label="Período">
    @foreach ($periods as $p)
        <a href="{{ request()->fullUrlWithQuery(['dias' => $p]) }}" @class(['active' => $p === $days])>{{ $p }} dias</a>
    @endforeach
</div>
