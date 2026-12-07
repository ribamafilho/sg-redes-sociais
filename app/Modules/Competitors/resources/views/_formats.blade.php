{{-- Barra empilhada com a divisão de formatos. $formats: ['reel' => n, ...] --}}
@php $total = array_sum($formats); @endphp
@if ($total === 0)
    <span class="muted small">Sem posts no período</span>
@else
    <div class="format-bar" role="img" aria-label="@foreach ($formats as $k => $n){{ $n ? \App\Modules\Competitors\Services\CompetitorAnalytics::FORMATS[$k].': '.$n.'. ' : '' }}@endforeach">
        @foreach ($formats as $k => $n)
            @if ($n)<span class="fmt-{{ $k }}" style="flex: {{ $n }}" title="{{ \App\Modules\Competitors\Services\CompetitorAnalytics::FORMATS[$k] }}: {{ $n }}"></span>@endif
        @endforeach
    </div>
    @if (! empty($withLegend))
        <div class="format-legend">
            @foreach ($formats as $k => $n)
                @if ($n)<span><i class="fmt-{{ $k }}"></i>{{ \App\Modules\Competitors\Services\CompetitorAnalytics::FORMATS[$k] }} {{ round($n / $total * 100) }}%</span>@endif
            @endforeach
        </div>
    @endif
@endif
