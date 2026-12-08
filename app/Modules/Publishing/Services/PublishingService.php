<?php

namespace App\Modules\Publishing\Services;

use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Publishing\Models\Publication;
use App\Modules\Publishing\Models\PublicationItem;
use App\Support\Meta\GraphClient;
use App\Support\Meta\MetaApiException;
use App\Support\System\Activity;
use App\Support\System\Alerts;
use Illuminate\Support\Facades\Log;

/**
 * Publica no Instagram pela Content Publishing API, em etapas que o cron repete:
 *   1. cria os "containers" de mídia na Meta (a Meta baixa o arquivo pela URL);
 *   2. espera a Meta terminar de processar (vídeos levam alguns minutos);
 *   3. no horário agendado, publica.
 */
class PublishingService
{
    public function __construct(private readonly GraphClient $graph) {}

    /** @return array{published: int, failed: int} */
    public function processDue(): array
    {
        $result = ['published' => 0, 'failed' => 0];
        $lead = (int) config('publishing.video_lead_minutes', 20);

        $candidates = Publication::with(['items', 'account'])
            ->whereIn('status', [Publication::STATUS_SCHEDULED, Publication::STATUS_PROCESSING])
            ->where('scheduled_at', '<=', now()->addMinutes($lead))
            ->orderBy('scheduled_at')
            ->get();

        foreach ($candidates as $publication) {
            // Imagens só começam no horário; vídeos começam antes para dar tempo de processar.
            if ($publication->status === Publication::STATUS_SCHEDULED
                && ! $publication->hasVideo()
                && $publication->scheduled_at->isFuture()) {
                continue;
            }

            $this->advance($publication);
            $publication->refresh();
            $result['published'] += (int) ($publication->status === Publication::STATUS_PUBLISHED);
            $result['failed'] += (int) ($publication->status === Publication::STATUS_FAILED);
        }

        return $result;
    }

    /** Executa a próxima etapa possível de uma publicação. */
    public function advance(Publication $publication): void
    {
        $account = $publication->account;
        if (! $account || $account->status !== InstagramAccount::STATUS_ACTIVE) {
            // Espera até 24h pela reconexão; depois disso, publicar fora de hora não faz sentido.
            if ($account && $publication->scheduled_at->gt(now()->subHours(24))) {
                $publication->update(['error' => 'Aguardando a conta ser conectada de novo para publicar.']);

                return;
            }
            $this->fail($publication, 'A conta do Instagram ficou desconectada e o horário passou. Reagende.');

            return;
        }

        try {
            if ($publication->status === Publication::STATUS_SCHEDULED) {
                $publication->update([
                    'status' => Publication::STATUS_PROCESSING,
                    'processing_started_at' => now(),
                    'error' => null,
                ]);
            }

            if ($this->timedOut($publication)) {
                $this->fail($publication, 'A Meta demorou demais para processar a mídia. Tente de novo.');

                return;
            }

            if (! $this->prepareContainers($publication, $account)) {
                return; // ainda processando; o cron tenta de novo
            }

            if ($publication->scheduled_at->isFuture()) {
                return; // pronto, aguardando o horário
            }

            $this->publish($publication, $account);
        } catch (MetaApiException $e) {
            $this->handleError($publication, $account, $e);
        }
    }

    /**
     * Cria (ou confere) os containers. Devolve true quando o container principal está pronto.
     */
    private function prepareContainers(Publication $publication, InstagramAccount $account): bool
    {
        $token = $account->access_token;

        if ($publication->type === Publication::TYPE_CAROUSEL && ! $publication->container_id) {
            $allReady = true;
            foreach ($publication->items as $item) {
                if (! $item->container_id) {
                    $item->update(['container_id' => $this->createTaggedContainer(
                        $account, $publication, fn () => $this->itemParams($item, carouselItem: true),
                    )]);
                }
                $allReady = $this->containerReady($item->container_id, $token) && $allReady;
            }
            if (! $allReady) {
                return false;
            }

            $publication->update(['container_id' => $this->createContainer($account, array_filter([
                'media_type' => 'CAROUSEL',
                'children' => $publication->items->pluck('container_id')->implode(','),
                'caption' => $publication->caption,
            ]) + $this->extrasParams($publication))]);
        }

        if (! $publication->container_id) {
            $publication->update(['container_id' => $this->createTaggedContainer(
                $account, $publication, fn () => $this->mainParams($publication),
            )]);
        }

        return $this->containerReady($publication->container_id, $token);
    }

    private function publish(Publication $publication, InstagramAccount $account): void
    {
        $published = $this->graph->post("{$account->ig_user_id}/media_publish", [
            'creation_id' => $publication->container_id,
        ], $account->access_token);

        $mediaId = $published['id'];
        $permalink = null;
        try {
            $permalink = $this->graph->get($mediaId, ['fields' => 'permalink'], $account->access_token)['permalink'] ?? null;
        } catch (MetaApiException) {
            // O post já foi publicado; o link é só um detalhe.
        }

        $publication->update([
            'status' => Publication::STATUS_PUBLISHED,
            'ig_media_id' => $mediaId,
            'permalink' => $permalink,
            'published_at' => now(),
            'error' => null,
        ]);
        Activity::log('publicacoes', 'publicada', $publication->typeLabel()." publicado em @{$account->username}", [
            'publicacao' => $publication->id, 'link' => $permalink,
        ]);
    }

    private function mainParams(Publication $publication): array
    {
        $item = $publication->items->first();
        $params = match ($publication->type) {
            Publication::TYPE_REEL => array_filter([
                'media_type' => 'REELS',
                'video_url' => $item->url(),
                'share_to_feed' => $publication->share_to_feed ? 'true' : 'false',
                'cover_url' => $publication->coverUrl(),
                'trial_params' => $publication->trial_graduation
                    ? json_encode(['graduation_strategy' => $publication->trial_graduation])
                    : null,
            ]),
            Publication::TYPE_STORY => ['media_type' => 'STORIES']
                + ($item->isVideo() ? ['video_url' => $item->url()] : ['image_url' => $item->url()]),
            default => ['image_url' => $item->url()],
        };

        if ($publication->type !== Publication::TYPE_STORY && filled($publication->caption)) {
            $params['caption'] = $publication->caption;
        }

        $tags = $this->userTags($publication);
        if ($tags !== []) {
            $params['user_tags'] = json_encode($tags);
        }

        return $params + $this->extrasParams($publication);
    }

    /** Colaboradores (collab) e localização: só em post, carrossel (container principal) e reel. */
    private function extrasParams(Publication $publication): array
    {
        if (! in_array($publication->type, Publication::COLLAB_TYPES, true)) {
            return [];
        }

        $params = [];
        if (! empty($publication->collaborators)) {
            $params['collaborators'] = json_encode(array_values($publication->collaborators));
        }
        if (filled($publication->location_id)) {
            $params['location_id'] = $publication->location_id;
        }

        return $params;
    }

    private function itemParams(PublicationItem $item, bool $carouselItem): array
    {
        $params = $item->isVideo()
            ? ['media_type' => 'VIDEO', 'video_url' => $item->url()]
            : ['image_url' => $item->url()];

        if ($carouselItem) {
            $params['is_carousel_item'] = 'true';
            // Marcações do carrossel vão na primeira imagem.
            if ($item->position === 0 && ! $item->isVideo()) {
                $tags = $this->userTags($item->publication);
                if ($tags !== []) {
                    $params['user_tags'] = json_encode($tags);
                }
            }
        }

        return $params;
    }

    /**
     * Monta as marcações. Em stories a posição é opcional; em fotos é obrigatória,
     * então as marcações ficam espalhadas na parte de baixo da imagem.
     *
     * @return list<array{username: string, x?: float, y?: float}>
     */
    public function userTags(Publication $publication): array
    {
        $usernames = array_slice($publication->mentions ?? [], 0, Publication::MAX_MENTIONS);
        if ($usernames === [] || $publication->type === Publication::TYPE_REEL) {
            return [];
        }

        if ($publication->type === Publication::TYPE_STORY) {
            return array_map(fn ($u) => ['username' => $u], $usernames);
        }

        $count = count($usernames);

        return array_map(fn ($u, $i) => [
            'username' => $u,
            'x' => round(($i + 1) / ($count + 1), 3),
            'y' => 0.9,
        ], $usernames, array_keys($usernames));
    }

    /**
     * Cria o container e, se a Meta recusar algum perfil marcado ("Invalid user id"),
     * descobre quais perfis são inválidos, tira só esses e cria de novo com os demais.
     *
     * @param  callable(): array  $params  recalculado depois de remover perfis
     */
    private function createTaggedContainer(InstagramAccount $account, Publication $publication, callable $params): string
    {
        $first = $params();
        try {
            return $this->createContainer($account, $first);
        } catch (MetaApiException $e) {
            if (! isset($first['user_tags']) || ! $this->isInvalidTagError($e)) {
                throw $e;
            }
        }

        $base = $first;
        // Testa cada perfil sem colaboradores e local, para não confundir erros de um com o outro.
        unset($base['user_tags'], $base['collaborators'], $base['location_id']);
        $invalid = [];
        foreach (json_decode($first['user_tags'], true) as $tag) {
            try {
                // Container de teste só com este perfil; nunca é publicado e a Meta o descarta em 24h.
                $this->createContainer($account, $base + ['user_tags' => json_encode([$tag])]);
            } catch (MetaApiException $e) {
                if (! $this->isInvalidTagError($e)) {
                    throw $e;
                }
                $invalid[] = $tag['username'];
            }
        }

        $publication->update([
            'mentions' => array_values(array_diff($publication->mentions ?? [], $invalid)),
            'skipped_mentions' => array_values(array_unique([...($publication->skipped_mentions ?? []), ...$invalid])),
        ]);
        Log::info("Publicação {$publication->id}: perfis não marcados", $invalid);

        return $this->createContainer($account, $params());
    }

    private function isInvalidTagError(MetaApiException $e): bool
    {
        return (bool) preg_match('/invalid user|user ?id|user_tags|username/i', $e->getMessage());
    }

    private function createContainer(InstagramAccount $account, array $params): string
    {
        return $this->graph->post("{$account->ig_user_id}/media", $params, $account->access_token)['id'];
    }

    private function containerReady(string $containerId, string $token): bool
    {
        $status = $this->graph->get($containerId, ['fields' => 'status_code,status'], $token);

        return match ($status['status_code'] ?? 'IN_PROGRESS') {
            'FINISHED', 'PUBLISHED' => true,
            'ERROR', 'EXPIRED' => throw new MetaApiException(
                'A Meta recusou a mídia: '.($status['status'] ?? $status['status_code']).'. Confira formato, tamanho e duração.',
                -1,
            ),
            default => false,
        };
    }

    private function timedOut(Publication $publication): bool
    {
        $timeout = (int) config('publishing.processing_timeout_minutes', 120);

        return $publication->processing_started_at
            && $publication->processing_started_at->lt(now()->subMinutes($timeout))
            && $publication->scheduled_at->lt(now()->subMinutes($timeout));
    }

    private function handleError(Publication $publication, InstagramAccount $account, MetaApiException $e): void
    {
        Log::warning("Publicação {$publication->id} com erro", ['error' => $e->getMessage(), 'code' => $e->metaCode]);

        if ($e->isAuthError()) {
            $account->markNeedsReconnect($e->getMessage());
            $this->fail($publication, 'A Meta recusou o acesso. Reconecte a conta e reagende.');

            return;
        }

        if ($e->isRateLimit()) {
            $publication->update(['error' => 'Limite de uso da Meta atingido; nova tentativa em alguns minutos.']);

            return;
        }

        $attempts = $publication->attempts + 1;
        // Erro definitivo na mídia (-1) não adianta repetir.
        if ($e->metaCode === -1 || $attempts >= (int) config('publishing.max_attempts', 3)) {
            $this->fail($publication, $e->getMessage(), $attempts);

            return;
        }

        $publication->update(['attempts' => $attempts, 'error' => $e->getMessage()]);
    }

    private function fail(Publication $publication, string $message, ?int $attempts = null): void
    {
        $publication->update([
            'status' => Publication::STATUS_FAILED,
            'error' => $message,
            'attempts' => $attempts ?? $publication->attempts,
            'container_id' => null,
        ]);
        $publication->items()->update(['container_id' => null]);
        Activity::log('publicacoes', 'falhou', $publication->typeLabel()." #{$publication->id} não foi publicado: {$message}", ['publicacao' => $publication->id]);
        Alerts::raise('publicacao:'.$publication->id, 'Publicação falhou',
            $publication->typeLabel()." agendado para ".$publication->scheduled_at?->format('d/m H:i')." não foi publicado: {$message}");
    }

    /**
     * Libera espaço na hospedagem: apaga as mídias de publicações concluídas (publicadas, canceladas
     * ou com falha) há mais de N dias e arquivos soltos que nenhuma publicação usa. O post continua no Instagram.
     */
    public function cleanupMedia(MediaStorage $storage): int
    {
        $days = (int) config('publishing.keep_media_days', 60);
        $limit = now()->subDays($days);
        $removed = 0;

        Publication::with('items')
            ->whereIn('status', [Publication::STATUS_PUBLISHED, Publication::STATUS_CANCELLED, Publication::STATUS_FAILED])
            ->where('updated_at', '<', $limit)
            ->whereNull('media_removed_at')
            ->each(function (Publication $publication) use ($storage, &$removed) {
                foreach ($publication->items as $item) {
                    $storage->delete($item->path);
                    $removed++;
                }
                if ($publication->cover_path) {
                    $storage->delete($publication->cover_path);
                }
                $publication->update(['media_removed_at' => now()]);
            });

        // Arquivos que ficaram sem dono (por exemplo, de publicações apagadas).
        $used = PublicationItem::pluck('path')->merge(Publication::whereNotNull('cover_path')->pluck('cover_path'))->flip();
        foreach (glob($storage->absolutePath('[0-9][0-9][0-9][0-9]/[0-9][0-9]/*')) ?: [] as $file) {
            $relative = substr($file, strlen($storage->absolutePath('')));
            if (is_file($file) && filemtime($file) < $limit->getTimestamp() && ! $used->has($relative)) {
                @unlink($file);
                $removed++;
            }
        }

        return $removed;
    }
}
