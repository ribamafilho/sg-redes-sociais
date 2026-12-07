@props(['points' => [], 'title' => '', 'subtitle' => null, 'id' => null, 'zero' => true])
@php
    // $points: ['2026-12-01' => 123, ...] em ordem cronológica.
    $id ??= 'chart-'.\Illuminate\Support\Str::random(6);
    $values = array_values($points);
    $dates = array_keys($points);
    $n = count($values);
    $W = 640; $H = 220; $padL = 44; $padR = 56; $padT = 16; $padB = 28;
    $fmt = fn ($v) => number_format((float) $v, 0, ',', '.');
    $compact = function ($v) {
        if ($v >= 1000000) return rtrim(rtrim(number_format($v / 1000000, 1, ',', ''), '0'), ',').' mi';
        if ($v >= 10000 && fmod($v, 1000) == 0) return rtrim(rtrim(number_format($v / 1000, 1, ',', ''), '0'), ',').' mil';
        return number_format($v, 0, ',', '.');
    };
    $max = $n ? max($values) : 0;
    // Topo "redondo" do eixo: 1, 2, 2,5 ou 5 x 10^k
    $niceMax = 1;
    if ($max > 0) {
        $exp = 10 ** floor(log10($max));
        foreach ([1, 2, 2.5, 5, 10] as $m) { if ($m * $exp >= $max) { $niceMax = $m * $exp; break; } }
    }
    $niceMin = 0;
    if (! $zero && $n) {
        // Linhas podem começar acima de zero (ex.: seguidores), para mostrar a variação.
        $min = min($values); $range = max($max - $min, 1);
        $step = 10 ** floor(log10($range));
        foreach ([1, 2, 2.5, 5, 10] as $m) { if ($m * $step * 2 >= $range) { $step *= $m; break; } }
        $niceMin = floor($min / $step) * $step;
        $niceMax = max(ceil($max / $step) * $step, $niceMin + 2 * $step);
    }
    $ticks = [$niceMin, ($niceMin + $niceMax) / 2, $niceMax];
    $x = fn ($i) => $padL + ($n > 1 ? $i * ($W - $padL - $padR) / ($n - 1) : ($W - $padL - $padR) / 2);
    $y = fn ($v) => $padT + ($H - $padT - $padB) * (1 - (($niceMax - $niceMin) ? ($v - $niceMin) / ($niceMax - $niceMin) : 0));
    $line = '';
    foreach ($values as $i => $v) { $line .= ($i ? ' L' : 'M').round($x($i), 1).' '.round($y($v), 1); }
    $area = $n ? $line.' L'.round($x($n - 1), 1).' '.($H - $padB).' L'.round($x(0), 1).' '.($H - $padB).' Z' : '';
    $label = fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m');
    $xLabels = $n ? array_unique([0, intdiv($n - 1, 2), $n - 1]) : [];
    $json = collect($dates)->map(fn ($d, $i) => ['d' => \Illuminate\Support\Carbon::parse($d)->format('d/m/Y'), 'v' => $fmt($values[$i]), 'x' => round($x($i), 1), 'y' => round($y($values[$i]), 1)])->values();
@endphp
<figure class="chart" id="{{ $id }}" data-points='@json($json)' data-w="{{ $W }}">
    <figcaption>
        <span class="chart-title">{{ $title }}</span>
        @if ($subtitle)<span class="chart-sub">{{ $subtitle }}</span>@endif
    </figcaption>
    @if ($n < 2)
        <p class="chart-empty">Ainda não há dias suficientes para o gráfico. Ele aparece depois de 2 dias de coleta.</p>
    @else
    <div class="chart-plot">
        <svg viewBox="0 0 {{ $W }} {{ $H }}" role="img" aria-label="{{ $title }}: de {{ $fmt($values[0]) }} em {{ $label($dates[0]) }} a {{ $fmt($values[$n - 1]) }} em {{ $label($dates[$n - 1]) }}">
            @foreach ($ticks as $t)
                <line class="grid" x1="{{ $padL }}" x2="{{ $W - $padR }}" y1="{{ $y($t) }}" y2="{{ $y($t) }}"/>
                <text class="tick" x="{{ $padL - 8 }}" y="{{ $y($t) + 4 }}" text-anchor="end">{{ $compact($t) }}</text>
            @endforeach
            @foreach ($xLabels as $i)
                <text class="tick" x="{{ $x($i) }}" y="{{ $H - 8 }}" text-anchor="{{ $i === 0 ? 'start' : ($i === $n - 1 ? 'end' : 'middle') }}">{{ $label($dates[$i]) }}</text>
            @endforeach
            <path class="area" d="{{ $area }}"/>
            <path class="line" d="{{ $line }}"/>
            <circle class="end-dot" cx="{{ $x($n - 1) }}" cy="{{ $y($values[$n - 1]) }}" r="4"/>
            <text class="end-label" x="{{ $x($n - 1) + 10 }}" y="{{ $y($values[$n - 1]) + 4 }}">{{ $compact($values[$n - 1]) }}</text>
            <line class="crosshair" x1="0" x2="0" y1="{{ $padT }}" y2="{{ $H - $padB }}" hidden/>
            <circle class="hover-dot" r="4" hidden/>
            <rect class="hit" x="{{ $padL }}" y="0" width="{{ $W - $padL - $padR }}" height="{{ $H }}"/>
        </svg>
        <div class="chart-tip" role="status" hidden></div>
    </div>
    <details class="chart-table">
        <summary>Ver em tabela</summary>
        <table class="table compact">
            <thead><tr><th>Dia</th><th class="num">{{ $title }}</th></tr></thead>
            <tbody>@foreach ($dates as $i => $d)<tr><td>{{ \Illuminate\Support\Carbon::parse($d)->format('d/m/Y') }}</td><td class="num">{{ $fmt($values[$i]) }}</td></tr>@endforeach</tbody>
        </table>
    </details>
    @endif
</figure>
