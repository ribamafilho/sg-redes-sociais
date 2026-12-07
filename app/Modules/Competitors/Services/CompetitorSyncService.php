<?php

namespace App\Modules\Competitors\Services;

use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Competitors\Models\Competitor;
use App\Modules\Competitors\Models\CompetitorMedia;
use App\Modules\Competitors\Models\CompetitorSnapshot;
use App\Support\Meta\GraphClient;
use App\Support\Meta\MetaApiException;
use Illuminate\Support\Carbon;

/**
 * Coleta dados públicos de perfis comerciais/criadores pela Business Discovery,
 * a forma oficial da Meta para ver números de outras contas. Nada de scraping:
 * a chamada sai da sua conta conectada e só lê o que o perfil já mostra em público.
 */
class CompetitorSyncService
{
    private const PROFILE_FIELDS = 'id,username,name,biography,website,profile_picture_url,followers_count,follows_count,media_count';

    private const MEDIA_FIELDS = 'id,caption,media_type,media_product_type,timestamp,permalink,like_count,comments_count,media_url,thumbnail_url';

    public function __construct(private readonly GraphClient $graph) {}

    /** A conta conectada que faz as consultas. */
    public function viewer(): ?InstagramAccount
    {
        return InstagramAccount::active()->orderBy('id')->first();
    }

    /** Garante que cada conta conectada também aparece no comparativo. */
    public function ensureOwnProfiles(): void
    {
        foreach (InstagramAccount::active()->get() as $account) {
            Competitor::updateOrCreate(
                ['username' => strtolower($account->username)],
                ['instagram_account_id' => $account->id],
            );
        }
    }

    /**
     * @param  int  $pages  páginas de 50 posts (a primeira coleta busca mais histórico)
     *
     * @throws MetaApiException em erro de token ou limite de uso, para interromper a rodada
     */
    public function sync(Competitor $competitor, InstagramAccount $viewer, int $pages = 1): void
    {
        $after = null;
        $withViews = true;

        for ($page = 0; $page < $pages; $page++) {
            try {
                $data = $this->fetch($competitor->username, $viewer, $after, $withViews);
            } catch (MetaApiException $e) {
                if ($e->isAuthError() || $e->isRateLimit()) {
                    throw $e;
                }
                // Se a versão da API não aceitar view_count, tenta de novo sem ele.
                if ($withViews && str_contains($e->getMessage(), 'view_count')) {
                    $withViews = false;
                    $page--;

                    continue;
                }
                $this->markFailed($competitor, $e);

                return;
            }

            if ($page === 0) {
                $this->storeProfile($competitor, $data);
            }

            foreach ($data['media']['data'] ?? [] as $item) {
                $this->storeMedia($competitor, $item);
            }

            $after = $data['media']['paging']['cursors']['after'] ?? null;
            if (! $after) {
                break;
            }
        }
    }

    private function fetch(string $username, InstagramAccount $viewer, ?string $after, bool $withViews): array
    {
        $mediaFields = self::MEDIA_FIELDS.($withViews ? ',view_count' : '');
        $media = 'media'.($after ? '.after('.$after.')' : '').'.limit(50){'.$mediaFields.'}';

        $body = $this->graph->get($viewer->ig_user_id, [
            'fields' => 'business_discovery.username('.$username.'){'.self::PROFILE_FIELDS.','.$media.'}',
        ], $viewer->access_token);

        return $body['business_discovery'] ?? [];
    }

    private function storeProfile(Competitor $competitor, array $data): void
    {
        $competitor->update([
            'ig_id' => $data['id'] ?? $competitor->ig_id,
            'name' => $data['name'] ?? null,
            'biography' => $data['biography'] ?? null,
            'website' => $data['website'] ?? null,
            'profile_picture_url' => $data['profile_picture_url'] ?? null,
            'followers_count' => $data['followers_count'] ?? null,
            'follows_count' => $data['follows_count'] ?? null,
            'media_count' => $data['media_count'] ?? null,
            'status' => Competitor::STATUS_ACTIVE,
            'last_error' => null,
            'last_synced_at' => now(),
        ]);

        CompetitorSnapshot::updateOrCreate(
            ['competitor_id' => $competitor->id, 'date' => today()->toDateString()],
            [
                'followers_count' => $data['followers_count'] ?? null,
                'follows_count' => $data['follows_count'] ?? null,
                'media_count' => $data['media_count'] ?? null,
            ],
        );
    }

    private function storeMedia(Competitor $competitor, array $item): void
    {
        if (empty($item['id'])) {
            return;
        }

        CompetitorMedia::updateOrCreate(['ig_media_id' => $item['id']], [
            'competitor_id' => $competitor->id,
            'media_type' => $item['media_type'] ?? null,
            'media_product_type' => $item['media_product_type'] ?? null,
            'caption' => $item['caption'] ?? null,
            'permalink' => $item['permalink'] ?? null,
            'media_url' => $item['media_url'] ?? null,
            'thumbnail_url' => $item['thumbnail_url'] ?? null,
            'posted_at' => isset($item['timestamp']) ? Carbon::parse($item['timestamp'])->setTimezone(config('app.timezone')) : null,
            // Curtidas ocultas pelo dono não vêm na resposta: fica vazio, não zero.
            'like_count' => $item['like_count'] ?? null,
            'comments_count' => $item['comments_count'] ?? null,
            'view_count' => $item['view_count'] ?? null,
        ]);
    }

    private function markFailed(Competitor $competitor, MetaApiException $e): void
    {
        $notFound = $e->metaCode === 110 || preg_match('/cannot find|not.*(business|creator)|does not exist/i', $e->getMessage());

        $competitor->update([
            'status' => $notFound ? Competitor::STATUS_NOT_FOUND : Competitor::STATUS_ERROR,
            'last_error' => $notFound
                ? 'Perfil não encontrado. Confira o @ e se é uma conta comercial ou de criador (perfis pessoais e privados não aparecem).'
                : $e->getMessage(),
        ]);
    }
}
