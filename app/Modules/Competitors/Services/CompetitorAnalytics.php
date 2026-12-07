<?php

namespace App\Modules\Competitors\Services;

use App\Modules\Competitors\Models\Competitor;
use App\Modules\Competitors\Models\CompetitorMedia;
use Illuminate\Support\Collection;

/**
 * Transforma os dados coletados em comparativos: crescimento, frequência, formatos,
 * engajamento, melhores horários e posts de destaque.
 */
class CompetitorAnalytics
{
    public const FORMATS = ['reel' => 'Reels', 'carrossel' => 'Carrosséis', 'foto' => 'Fotos', 'video' => 'Vídeos'];

    public const WEEKDAYS = ['Dom', 'Seg', 'Ter', 'Qua', 'Qui', 'Sex', 'Sáb'];

    /** Blocos de 3 horas para o mapa de horários. */
    public const HOUR_BLOCKS = ['0h–3h', '3h–6h', '6h–9h', '9h–12h', '12h–15h', '15h–18h', '18h–21h', '21h–24h'];

    /**
     * Resumo de um perfil no período.
     *
     * @return array<string, mixed>
     */
    public function summary(Competitor $competitor, int $days): array
    {
        $since = now()->subDays($days);
        $posts = $competitor->media->filter(fn (CompetitorMedia $m) => $m->posted_at && $m->posted_at->gte($since));
        $followers = (int) $competitor->followers_count;

        [$growth, $growthPct, $growthDays] = $this->growth($competitor, $days);

        $formats = array_fill_keys(array_keys(self::FORMATS), 0);
        foreach ($posts as $p) {
            $formats[$p->format()]++;
        }

        $reels = $posts->filter(fn ($p) => $p->format() === 'reel' && $p->view_count !== null);

        return [
            'competitor' => $competitor,
            'followers' => $competitor->followers_count,
            'growth' => $growth,
            'growth_pct' => $growthPct,
            'growth_days' => $growthDays,
            'posts' => $posts->count(),
            'per_week' => round($posts->count() / max($days / 7, 1), 1),
            'formats' => $formats,
            'avg_likes' => $this->avg($posts->pluck('like_count')),
            'avg_comments' => $this->avg($posts->pluck('comments_count')),
            'avg_views' => $this->avg($reels->pluck('view_count')),
            'engagement' => $followers > 0 && $posts->isNotEmpty()
                ? round($posts->avg(fn ($p) => $p->interactions()) / $followers * 100, 2)
                : null,
            'last_post' => $competitor->media->first()?->posted_at,
        ];
    }

    /**
     * Variação de seguidores entre o registro mais antigo do período e o mais recente.
     *
     * @return array{0: ?int, 1: ?float, 2: int}
     */
    private function growth(Competitor $competitor, int $days): array
    {
        $snaps = $competitor->snapshots->filter(fn ($s) => $s->date->gte(today()->subDays($days)) && $s->followers_count !== null);
        if ($snaps->count() < 2) {
            return [null, null, 0];
        }
        $first = $snaps->first();
        $last = $snaps->last();
        $diff = (int) $last->followers_count - (int) $first->followers_count;
        $pct = $first->followers_count > 0 ? round($diff / $first->followers_count * 100, 2) : null;

        return [$diff, $pct, (int) $first->date->diffInDays($last->date)];
    }

    private function avg(Collection $values): ?float
    {
        $values = $values->filter(fn ($v) => $v !== null);

        return $values->isEmpty() ? null : round($values->avg(), 1);
    }

    /**
     * Engajamento médio (% dos seguidores) por dia da semana e bloco de 3h.
     *
     * @param  Collection<int, CompetitorMedia>  $posts  com competitor carregado
     * @return array{cells: array<int, array<int, array{avg: ?float, n: int}>>, max: float, best: list<array{day: string, block: string, avg: float, n: int}>}
     */
    public function heatmap(Collection $posts): array
    {
        $tz = config('app.timezone');
        $acc = [];
        foreach ($posts as $p) {
            $followers = (int) $p->competitor?->followers_count;
            if (! $p->posted_at || $followers <= 0) {
                continue;
            }
            $local = $p->posted_at->copy()->timezone($tz);
            $acc[$local->dayOfWeek][intdiv($local->hour, 3)][] = $p->interactions() / $followers * 100;
        }

        $cells = [];
        $max = 0.0;
        $all = [];
        foreach (range(0, 6) as $d) {
            foreach (range(0, 7) as $b) {
                $vals = $acc[$d][$b] ?? [];
                $avg = $vals ? round(array_sum($vals) / count($vals), 2) : null;
                $cells[$d][$b] = ['avg' => $avg, 'n' => count($vals)];
                // Só considera "melhor horário" com pelo menos 2 posts, para não premiar um acaso.
                if ($avg !== null && count($vals) >= 2) {
                    $max = max($max, $avg);
                    $all[] = ['day' => self::WEEKDAYS[$d], 'block' => self::HOUR_BLOCKS[$b], 'avg' => $avg, 'n' => count($vals)];
                }
            }
        }
        usort($all, fn ($a, $b) => $b['avg'] <=> $a['avg']);

        return ['cells' => $cells, 'max' => $max, 'best' => array_slice($all, 0, 3)];
    }

    /**
     * Posts com mais engajamento em relação ao tamanho do perfil.
     *
     * @param  Collection<int, CompetitorMedia>  $posts
     * @return Collection<int, CompetitorMedia>
     */
    public function topPosts(Collection $posts, int $limit = 8): Collection
    {
        return $posts
            ->filter(fn ($p) => (int) $p->competitor?->followers_count > 0)
            ->sortByDesc(fn ($p) => $p->interactions() / $p->competitor->followers_count)
            ->take($limit)
            ->values();
    }

    /**
     * Frases curtas comparando a sua conta com a média dos concorrentes.
     *
     * @param  array<string, mixed>|null  $own
     * @param  list<array<string, mixed>>  $rivals
     * @return list<string>
     */
    public function takeaways(?array $own, array $rivals, array $heatmap): array
    {
        $rivals = array_values(array_filter($rivals, fn ($r) => $r['posts'] > 0));
        if (! $own || $rivals === []) {
            return [];
        }
        $out = [];
        $fmt = fn ($v, $d = 1) => number_format($v, $d, ',', '.');

        $rivalEng = array_filter(array_column($rivals, 'engagement'), fn ($v) => $v !== null);
        if ($own['engagement'] !== null && $rivalEng) {
            $avg = array_sum($rivalEng) / count($rivalEng);
            $diff = $avg > 0 ? ($own['engagement'] - $avg) / $avg * 100 : 0;
            $comparison = match (true) {
                abs($diff) < 10 => 'parecido com a média',
                $diff > 0 => $fmt($diff, 0).'% acima da média',
                default => $fmt(abs($diff), 0).'% abaixo da média',
            };
            $out[] = sprintf('Seu engajamento médio por post é %s%%, %s dos concorrentes (%s%%).', $fmt($own['engagement'], 2), $comparison, $fmt($avg, 2));
        }

        $avgWeek = array_sum(array_column($rivals, 'per_week')) / count($rivals);
        $out[] = sprintf('Você publica %s posts por semana; os concorrentes, %s em média.', $fmt($own['per_week']), $fmt($avgWeek));

        $rivalFormats = array_fill_keys(array_keys(self::FORMATS), 0);
        foreach ($rivals as $r) {
            foreach ($r['formats'] as $k => $v) {
                $rivalFormats[$k] += $v;
            }
        }
        $total = array_sum($rivalFormats);
        if ($total > 0) {
            $reelShare = $rivalFormats['reel'] / $total * 100;
            $ownTotal = max(array_sum($own['formats']), 1);
            $out[] = sprintf(
                'Reels são %s%% dos posts dos concorrentes e %s%% dos seus.',
                $fmt($reelShare, 0), $fmt($own['formats']['reel'] / $ownTotal * 100, 0),
            );
        }

        if ($heatmap['best'] !== []) {
            $b = $heatmap['best'][0];
            $out[] = sprintf('No seu nicho, o horário com mais engajamento é %s, %s.', $b['day'], $b['block']);
        }

        $growing = array_filter($rivals, fn ($r) => $r['growth_pct'] !== null);
        if ($growing) {
            usort($growing, fn ($a, $b) => $b['growth_pct'] <=> $a['growth_pct']);
            $top = $growing[0];
            if ($top['growth_pct'] > 0) {
                $out[] = sprintf('Quem mais cresceu foi @%s: +%s%% de seguidores em %d dias.', $top['competitor']->username, $fmt($top['growth_pct'], 1), $top['growth_days']);
            }
        }

        return $out;
    }
}
