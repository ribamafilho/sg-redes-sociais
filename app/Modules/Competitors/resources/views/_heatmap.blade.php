{{-- Mapa de engajamento médio por dia da semana e horário. --}}
@php
    use App\Modules\Competitors\Services\CompetitorAnalytics as A;
    $steps = ['#eef2fc', '#c9d6f5', '#93acea', '#5a80d9', '#2350c8'];
    $color = function ($cell) use ($heatmap, $steps) {
        if ($cell['avg'] === null || $cell['n'] < 2 || $heatmap['max'] <= 0) return null;
        $i = (int) min(4, floor($cell['avg'] / $heatmap['max'] * 4.999));
        return $steps[$i];
    };
    $pct = fn ($v) => number_format($v, 2, ',', '.').'%';
@endphp
<div class="heatmap-wrap">
    <table class="heatmap">
        <caption class="sr-only">Engajamento médio por dia e horário</caption>
        <thead><tr><th></th>@foreach (A::HOUR_BLOCKS as $b)<th scope="col">{{ $b }}</th>@endforeach</tr></thead>
        <tbody>
        @foreach ([1, 2, 3, 4, 5, 6, 0] as $d)
            <tr>
                <th scope="row">{{ A::WEEKDAYS[$d] }}</th>
                @foreach (range(0, 7) as $b)
                    @php $cell = $heatmap['cells'][$d][$b]; $bg = $color($cell); @endphp
                    <td @class(['empty' => ! $bg]) @if ($bg) style="background: {{ $bg }}" @endif
                        title="{{ A::WEEKDAYS[$d] }}, {{ A::HOUR_BLOCKS[$b] }}: {{ $cell['n'] ? $pct($cell['avg']).' de engajamento médio em '.$cell['n'].' post(s)' : 'nenhum post' }}{{ $cell['n'] === 1 ? ' (pouco para concluir)' : '' }}"></td>
                @endforeach
            </tr>
        @endforeach
        </tbody>
    </table>
    <div class="heatmap-legend"><span>Menos engajamento</span>@foreach ($steps as $s)<i style="background: {{ $s }}"></i>@endforeach<span>Mais</span><span class="muted"> · Cinza: menos de 2 posts</span></div>
</div>
@if ($heatmap['best'] !== [])
    <ol class="best-times">
        @foreach ($heatmap['best'] as $b)
            <li><strong>{{ $b['day'] }}, {{ $b['block'] }}</strong> <span class="muted small">{{ $pct($b['avg']) }} em média · {{ $b['n'] }} posts</span></li>
        @endforeach
    </ol>
@endif
