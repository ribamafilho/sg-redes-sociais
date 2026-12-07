<?php

namespace App\Modules\Insights\Services;

use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Insights\Models\AccountMetric;
use App\Modules\Insights\Models\Media;
use App\Modules\Insights\Models\MediaMetric;
use App\Support\Meta\GraphClient;
use App\Support\Meta\MetaApiException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Coleta insights da conta, dos posts/reels e dos stories pela Graph API e grava no banco.
 */
class InsightsSyncService
{
    /** Métricas diárias da conta (metric_type=total_value). */
    public const ACCOUNT_METRICS = [
        'reach', 'views', 'accounts_engaged', 'total_interactions',
        'likes', 'comments', 'shares', 'saves', 'replies', 'profile_links_taps',
    ];

    public const FEED_METRICS = ['reach', 'views', 'saved', 'shares', 'total_interactions', 'profile_visits', 'follows'];

    public const REELS_METRICS = ['reach', 'views', 'saved', 'shares', 'total_interactions', 'ig_reels_avg_watch_time', 'reels_skip_rate'];

    public const STORY_METRICS = ['reach', 'views', 'replies', 'shares', 'follows', 'profile_visits'];

    private const MEDIA_FIELDS = 'id,caption,media_type,media_product_type,permalink,thumbnail_url,media_url,timestamp,like_count,comments_count';

    public function __construct(private readonly GraphClient $graph) {}

    /**
     * @param  int  $accountDays  dias de métricas da conta a (re)buscar; a Meta pode atrasar até 48h
     * @param  int  $mediaDays  posts publicados nesse intervalo terão os insights atualizados
     * @return array{account_metrics: int, media: int, media_insights: int, stories: int, errors: list<string>}
     */
    public function sync(InstagramAccount $account, int $accountDays = 3, int $mediaDays = 7): array
    {
        $result = ['account_metrics' => 0, 'media' => 0, 'media_insights' => 0, 'stories' => 0, 'errors' => []];

        try {
            $this->syncProfile($account);
            $result['account_metrics'] = $this->syncAccountMetrics($account, $accountDays);
            [$result['media'], $result['media_insights']] = $this->syncMedia($account, $mediaDays, $result['errors']);
            $result['stories'] = $this->syncStories($account, $result['errors']);
            $account->update(['last_synced_at' => now(), 'last_error' => null]);
        } catch (MetaApiException $e) {
            if ($e->isAuthError()) {
                $account->markNeedsReconnect($e->getMessage());
            } else {
                $account->update(['last_error' => $e->getMessage()]);
            }
            Log::warning("Sincronização de @{$account->username} interrompida", ['error' => $e->getMessage(), 'code' => $e->metaCode]);
            $result['errors'][] = $e->getMessage();
        }

        return $result;
    }

    public function syncProfile(InstagramAccount $account): void
    {
        $profile = $this->graph->get($account->ig_user_id, [
            'fields' => 'username,name,profile_picture_url,followers_count,media_count',
        ], $account->access_token);

        $account->update([
            'username' => $profile['username'] ?? $account->username,
            'name' => $profile['name'] ?? $account->name,
            'profile_picture_url' => $profile['profile_picture_url'] ?? $account->profile_picture_url,
            'followers_count' => $profile['followers_count'] ?? $account->followers_count,
            'media_count' => $profile['media_count'] ?? $account->media_count,
        ]);

        // Guarda um retrato diário dos seguidores para mostrar o crescimento.
        if (isset($profile['followers_count'])) {
            $this->storeAccountMetric($account, today(), 'followers', (int) $profile['followers_count']);
        }
    }

    public function syncAccountMetrics(InstagramAccount $account, int $days): int
    {
        $stored = 0;
        for ($i = $days - 1; $i >= 0; $i--) {
            $day = today()->subDays($i);
            $body = $this->graph->get("{$account->ig_user_id}/insights", [
                'metric' => implode(',', self::ACCOUNT_METRICS),
                'period' => 'day',
                'metric_type' => 'total_value',
                'since' => $day->copy()->startOfDay()->timestamp,
                'until' => $day->copy()->endOfDay()->timestamp,
            ], $account->access_token);

            foreach ($body['data'] ?? [] as $row) {
                if (! isset($row['name'], $row['total_value']['value'])) {
                    continue;
                }
                $this->storeAccountMetric($account, $day, $row['name'], (int) $row['total_value']['value']);
                $stored++;
            }
        }

        return $stored;
    }

    /** @return array{0: int, 1: int} [mídias gravadas, mídias com insights atualizados] */
    public function syncMedia(InstagramAccount $account, int $mediaDays, array &$errors): array
    {
        $items = $this->graph->getAllPages("{$account->ig_user_id}/media", [
            'fields' => self::MEDIA_FIELDS,
            'limit' => 50,
        ], $account->access_token, maxPages: 2);

        $cutoff = now()->subDays($mediaDays);
        $saved = 0;
        $withInsights = 0;

        foreach ($items as $item) {
            $media = $this->storeMedia($account, $item);
            $saved++;

            if ($media->posted_at && $media->posted_at->lt($cutoff)) {
                continue;
            }

            $metrics = $media->isReel() ? self::REELS_METRICS : self::FEED_METRICS;
            if ($this->syncMediaInsights($media, $metrics, $account->access_token, $errors)) {
                $withInsights++;
            }
        }

        return [$saved, $withInsights];
    }

    /** Stories só ficam disponíveis por 24h; por isso a coleta roda de hora em hora. */
    public function syncStories(InstagramAccount $account, array &$errors): int
    {
        $body = $this->graph->get("{$account->ig_user_id}/stories", [
            'fields' => 'id,media_type,media_product_type,permalink,thumbnail_url,media_url,timestamp',
        ], $account->access_token);

        $count = 0;
        foreach ($body['data'] ?? [] as $item) {
            $item['media_product_type'] = 'STORY';
            $media = $this->storeMedia($account, $item);
            $this->syncMediaInsights($media, self::STORY_METRICS, $account->access_token, $errors);
            $count++;
        }

        return $count;
    }

    private function syncMediaInsights(Media $media, array $metrics, string $token, array &$errors): bool
    {
        try {
            $body = $this->graph->get("{$media->ig_media_id}/insights", [
                'metric' => implode(',', $metrics),
            ], $token);
        } catch (MetaApiException $e) {
            // Erros de token ou de limite interrompem tudo; os demais afetam só esta mídia.
            if ($e->isAuthError() || $e->isRateLimit()) {
                throw $e;
            }
            // A Meta não mostra insights de mídias com poucas visualizações: não é erro.
            if (stripos($e->getMessage(), 'not enough viewers') !== false) {
                $media->update(['insights_synced_at' => now()]);

                return false;
            }
            $errors[] = "Mídia {$media->ig_media_id}: {$e->getMessage()}";

            return false;
        }

        foreach ($body['data'] ?? [] as $row) {
            $value = $row['total_value']['value'] ?? $row['values'][0]['value'] ?? null;
            if (! isset($row['name']) || ! is_numeric($value)) {
                continue;
            }
            MediaMetric::updateOrCreate(
                ['ig_media_id' => $media->id, 'metric' => $row['name']],
                ['value' => (float) $value],
            );
        }

        $media->update(['insights_synced_at' => now()]);

        return true;
    }

    private function storeMedia(InstagramAccount $account, array $item): Media
    {
        return Media::updateOrCreate(
            ['ig_media_id' => $item['id']],
            [
                'instagram_account_id' => $account->id,
                'media_type' => $item['media_type'] ?? null,
                'media_product_type' => $item['media_product_type'] ?? null,
                'caption' => $item['caption'] ?? null,
                'permalink' => $item['permalink'] ?? null,
                'thumbnail_url' => $item['thumbnail_url'] ?? null,
                'media_url' => $item['media_url'] ?? null,
                'posted_at' => isset($item['timestamp']) ? Carbon::parse($item['timestamp'])->setTimezone(config('app.timezone')) : null,
                'like_count' => $item['like_count'] ?? null,
                'comments_count' => $item['comments_count'] ?? null,
            ],
        );
    }

    private function storeAccountMetric(InstagramAccount $account, Carbon $day, string $metric, int $value): void
    {
        AccountMetric::updateOrCreate(
            ['instagram_account_id' => $account->id, 'date' => $day->toDateString(), 'metric' => $metric],
            ['value' => $value],
        );
    }
}
