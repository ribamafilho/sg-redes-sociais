<?php

namespace App\Modules\Ideas\Services;

use App\Modules\Competitors\Models\CompetitorMedia;
use App\Modules\Hashtags\Models\HashtagMedia;
use App\Modules\Insights\Models\Media;
use Illuminate\Support\Str;

/**
 * Reúne o material que serve de referência para as ideias: o que mais engajou nos
 * concorrentes, nas hashtags do nicho e na própria conta. Cada item recebe um código
 * (C1, H1, P1...) para a IA citar de onde tirou a inspiração.
 */
class IdeaSources
{
    /** @var array<string, array{label: string, url: ?string}> */
    private array $refs = [];

    /** @return array{text: string, refs: array<string, array{label: string, url: ?string}>, counts: array<string, int>} */
    public function collect(): array
    {
        $this->refs = [];
        $sections = [];
        $counts = ['competitors' => 0, 'hashtags' => 0, 'own' => 0];

        $competitor = CompetitorMedia::with('competitor')
            ->where('posted_at', '>=', now()->subDays(30))
            ->whereHas('competitor', fn ($q) => $q->whereNull('instagram_account_id')->where('followers_count', '>', 0))
            ->get()
            ->sortByDesc(fn (CompetitorMedia $m) => $m->interactions() / $m->competitor->followers_count)
            ->take(12);
        if ($competitor->isNotEmpty()) {
            $lines = [];
            foreach ($competitor->values() as $i => $m) {
                $ref = 'C'.($i + 1);
                $eng = number_format($m->interactions() / $m->competitor->followers_count * 100, 2, ',', '.');
                $this->refs[$ref] = ['label' => '@'.$m->competitor->username.' ('.$m->format().')', 'url' => $m->permalink];
                $lines[] = sprintf('[%s] @%s (%s seguidores) · %s · %s curtidas, %s comentários%s · engajamento %s%% · legenda: "%s"',
                    $ref, $m->competitor->username, $m->competitor->followers_count, $m->format(), (int) $m->like_count, (int) $m->comments_count,
                    $m->view_count ? ', '.$m->view_count.' views' : '', $eng, $this->clip($m->caption));
            }
            $sections[] = "## Posts de concorrentes que mais engajaram (últimos 30 dias)\n".implode("\n", $lines);
            $counts['competitors'] = count($lines);
        }

        $hashtag = HashtagMedia::with('hashtag')
            ->where('source', 'top')
            ->where('posted_at', '>=', now()->subDays(30))
            ->get()
            ->sortByDesc(fn (HashtagMedia $m) => $m->interactions())
            ->unique('ig_media_id')
            ->take(12);
        if ($hashtag->isNotEmpty()) {
            $lines = [];
            foreach ($hashtag->values() as $i => $m) {
                $ref = 'H'.($i + 1);
                $this->refs[$ref] = ['label' => '#'.$m->hashtag->name.' ('.$m->format().')', 'url' => $m->permalink];
                $lines[] = sprintf('[%s] #%s · %s · %s curtidas, %s comentários · legenda: "%s"',
                    $ref, $m->hashtag->name, $m->format(), (int) $m->like_count, (int) $m->comments_count, $this->clip($m->caption));
            }
            $sections[] = "## Posts em destaque nas hashtags do nicho (últimos 30 dias)\n".implode("\n", $lines);
            $counts['hashtags'] = count($lines);
        }

        $recent = HashtagMedia::with('hashtag')->where('source', 'recent')->where('posted_at', '>=', now()->subDays(2))
            ->get()->sortByDesc(fn ($m) => $m->interactions())->take(8);
        if ($recent->isNotEmpty()) {
            $sections[] = "## O que está sendo postado agora nas hashtags (últimas 24-48h)\n"
                .$recent->map(fn ($m) => '- #'.$m->hashtag->name.': "'.$this->clip($m->caption, 160).'"')->implode("\n");
        }

        $own = Media::with('metrics')
            ->where('media_product_type', '!=', 'STORY')
            ->where('posted_at', '>=', now()->subDays(90))
            ->get()
            ->filter(fn (Media $m) => $m->metric('reach') !== null)
            ->sortByDesc(fn (Media $m) => $m->metric('reach'));
        if ($own->count() >= 3) {
            $lines = [];
            $pick = $own->take(6)->concat($own->count() > 9 ? $own->slice(-3) : collect());
            foreach ($pick->values() as $i => $m) {
                $ref = 'P'.($i + 1);
                $this->refs[$ref] = ['label' => 'seu post ('.$m->typeLabel().')', 'url' => $m->permalink];
                $lines[] = sprintf('[%s] %s · alcance %s · %s interações · %s salvamentos · %s compartilhamentos · legenda: "%s"',
                    $ref, $m->typeLabel(), (int) $m->metric('reach'), (int) $m->metric('total_interactions'),
                    (int) $m->metric('saved'), (int) $m->metric('shares'), $this->clip($m->caption));
            }
            $sections[] = "## Posts da própria conta, do maior para o menor alcance (os últimos da lista foram os mais fracos)\n".implode("\n", $lines);
            $counts['own'] = count($lines);
        }

        return ['text' => implode("\n\n", $sections), 'refs' => $this->refs, 'counts' => $counts];
    }

    private function clip(?string $caption, int $limit = 300): string
    {
        $text = preg_replace('/\s+/u', ' ', (string) $caption);

        return str_replace('"', "'", Str::limit(trim($text), $limit));
    }
}
