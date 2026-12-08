<?php

namespace App\Modules\Hashtags\Services;

use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Hashtags\Models\Hashtag;
use App\Modules\Hashtags\Models\HashtagMedia;
use App\Modules\Hashtags\Models\HashtagQuery;
use App\Support\Meta\GraphClient;
use App\Support\Meta\MetaApiException;
use Illuminate\Support\Carbon;

/**
 * Coleta os posts em destaque e os mais recentes de hashtags públicas pela busca oficial
 * de hashtags da Meta (recurso "Instagram Public Content Access").
 */
class HashtagSyncService
{
    private const FIELDS = 'id,caption,media_type,permalink,media_url,timestamp,like_count,comments_count';

    public function __construct(private readonly GraphClient $graph) {}

    public function viewer(): ?InstagramAccount
    {
        return InstagramAccount::active()->orderBy('id')->first();
    }

    /** Hashtags novas (fora das usadas na semana) que ainda cabem no limite. */
    public function remainingThisWeek(): int
    {
        return max(0, Hashtag::WEEKLY_LIMIT - count(Hashtag::usedThisWeek()));
    }

    /** @throws MetaApiException em erro de token ou limite de uso */
    public function sync(Hashtag $hashtag, InstagramAccount $viewer): void
    {
        $used = Hashtag::usedThisWeek();
        if (! in_array($hashtag->name, $used, true) && count($used) >= Hashtag::WEEKLY_LIMIT) {
            $hashtag->update(['last_error' => 'Limite da Meta de 30 hashtags por semana atingido. A coleta volta nos próximos dias.']);

            return;
        }

        try {
            if (! $hashtag->ig_hashtag_id) {
                $found = $this->graph->get('ig_hashtag_search', ['user_id' => $viewer->ig_user_id, 'q' => $hashtag->name], $viewer->access_token);
                $this->logQuery($hashtag);
                $id = $found['data'][0]['id'] ?? null;
                if (! $id) {
                    $hashtag->update(['status' => Hashtag::STATUS_ERROR, 'last_error' => 'A Meta não encontrou essa hashtag.']);

                    return;
                }
                $hashtag->update(['ig_hashtag_id' => $id]);
            }

            foreach (['top' => 'top_media', 'recent' => 'recent_media'] as $source => $edge) {
                $body = $this->graph->get("{$hashtag->ig_hashtag_id}/{$edge}", [
                    'user_id' => $viewer->ig_user_id,
                    'fields' => self::FIELDS,
                    'limit' => 50,
                ], $viewer->access_token);
                foreach ($body['data'] ?? [] as $item) {
                    $this->store($hashtag, $source, $item);
                }
            }
            $this->logQuery($hashtag);
        } catch (MetaApiException $e) {
            if ($e->isAuthError() || $e->isRateLimit()) {
                throw $e;
            }
            if (self::isFeatureBlocked($e)) {
                $hashtag->update(['status' => Hashtag::STATUS_BLOCKED, 'last_error' => 'A busca por hashtag ainda não foi aprovada pela Meta para o app.']);

                return;
            }
            $hashtag->update(['status' => Hashtag::STATUS_ERROR, 'last_error' => $this->explain($e)]);

            return;
        }

        $hashtag->update(['status' => Hashtag::STATUS_ACTIVE, 'last_error' => null, 'last_synced_at' => now()]);
        // Mantém só 30 dias de posts para não crescer o banco à toa.
        $hashtag->media()->where('posted_at', '<', now()->subDays(30))->delete();
    }

    private function store(Hashtag $hashtag, string $source, array $item): void
    {
        if (empty($item['id'])) {
            return;
        }
        $existing = HashtagMedia::where('hashtag_id', $hashtag->id)->where('ig_media_id', $item['id'])->first();

        $values = [
            // Um post que já apareceu em "destaques" continua marcado assim.
            'source' => $existing?->source === 'top' ? 'top' : $source,
            'media_type' => $item['media_type'] ?? null,
            'caption' => $item['caption'] ?? null,
            'permalink' => $item['permalink'] ?? null,
            'media_url' => $item['media_url'] ?? null,
            'posted_at' => isset($item['timestamp']) ? Carbon::parse($item['timestamp'])->setTimezone(config('app.timezone')) : null,
            'like_count' => $item['like_count'] ?? null,
            'comments_count' => $item['comments_count'] ?? null,
        ];
        if ($existing) {
            // Campos que vieram vazios nesta resposta não apagam o que já foi coletado.
            $existing->update(array_filter($values, fn ($v) => $v !== null));

            return;
        }
        HashtagMedia::create($values + ['hashtag_id' => $hashtag->id, 'ig_media_id' => $item['id']]);
    }

    private function logQuery(Hashtag $hashtag): void
    {
        HashtagQuery::create(['name' => $hashtag->name, 'queried_at' => now()]);
    }

    public static function isFeatureBlocked(MetaApiException $e): bool
    {
        return $e->metaCode === 10 || $e->metaCode === 200 || (bool) preg_match('/permission|public content|feature|review/i', $e->getMessage());
    }

    private function explain(MetaApiException $e): string
    {
        $msg = $e->getMessage();
        if (preg_match('/sensitive|offensive/i', $msg)) {
            return 'A Meta bloqueia essa hashtag por considerá-la sensível.';
        }

        return 'A Meta não devolveu os posts desta hashtag. Tente de novo mais tarde.';
    }
}
