<?php

namespace Tests\Feature\Publishing;

use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Publishing\Models\Publication;
use App\Modules\Publishing\Services\PublishingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublishingServiceTest extends TestCase
{
    use RefreshDatabase;

    private InstagramAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['meta.graph_version' => 'v26.0', 'app.url' => 'https://app.exemplo.com.br']);
        $this->account = InstagramAccount::create([
            'ig_user_id' => 'ig1', 'username' => 'sg', 'page_id' => 'p', 'access_token' => 'tok',
        ]);
    }

    private function makePublication(string $type, array $items, array $attrs = []): Publication
    {
        $publication = Publication::create($attrs + [
            'instagram_account_id' => $this->account->id,
            'type' => $type,
            'caption' => 'Legenda #sg',
            'scheduled_at' => now()->subMinute(),
            'status' => Publication::STATUS_SCHEDULED,
        ]);
        foreach ($items as $i => $kind) {
            $publication->items()->create(['position' => $i, 'kind' => $kind, 'path' => "2026/12/f{$i}.".($kind === 'video' ? 'mp4' : 'jpg')]);
        }

        return $publication;
    }

    public function test_publishes_image_post_with_tags_at_bottom(): void
    {
        Http::fake([
            '*/ig1/media_publish' => Http::response(['id' => 'm123']),
            '*/ig1/media' => Http::response(['id' => 'c1']),
            '*/c1*' => Http::response(['status_code' => 'FINISHED']),
            '*/m123*' => Http::response(['permalink' => 'https://instagram.com/p/abc']),
        ]);
        $p = $this->makePublication('post', ['image'], ['mentions' => ['parceiro1', 'parceiro2']]);

        app(PublishingService::class)->processDue();

        $p->refresh();
        $this->assertSame(Publication::STATUS_PUBLISHED, $p->status);
        $this->assertSame('m123', $p->ig_media_id);
        $this->assertSame('https://instagram.com/p/abc', $p->permalink);

        Http::assertSent(function (Request $r) {
            if (! str_ends_with($r->url(), '/ig1/media')) {
                return false;
            }
            $tags = json_decode($r['user_tags'], true);

            return $r['image_url'] === 'https://app.exemplo.com.br/midia/2026/12/f0.jpg'
                && $r['caption'] === 'Legenda #sg'
                && $tags[0] === ['username' => 'parceiro1', 'x' => 0.333, 'y' => 0.9]
                && $r['access_token'] === 'tok';
        });
    }

    public function test_reel_sends_cover_collaborators_and_location(): void
    {
        Http::fake([
            '*/ig1/media_publish' => Http::response(['id' => 'm9']),
            '*/ig1/media' => Http::response(['id' => 'c9']),
            '*/c9*' => Http::response(['status_code' => 'FINISHED']),
            '*/m9*' => Http::response(['permalink' => 'https://instagram.com/reel/x']),
        ]);
        $this->makePublication('reel', ['video'], [
            'cover_path' => '2026/12/capa.jpg',
            'collaborators' => ['parceiro1', 'parceiro2'],
            'location_id' => '123456789',
        ]);

        app(PublishingService::class)->processDue();

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/ig1/media')
            && $r['media_type'] === 'REELS'
            && $r['cover_url'] === 'https://app.exemplo.com.br/midia/2026/12/capa.jpg'
            && json_decode($r['collaborators'], true) === ['parceiro1', 'parceiro2']
            && $r['location_id'] === '123456789');
    }

    public function test_trial_reel_sends_trial_params(): void
    {
        Http::fake([
            '*/ig1/media_publish' => Http::response(['id' => 'm7']),
            '*/ig1/media' => Http::response(['id' => 'c7']),
            '*/c7*' => Http::response(['status_code' => 'FINISHED']),
            '*/m7*' => Http::response([]),
        ]);
        $this->makePublication('reel', ['video'], ['trial_graduation' => 'SS_PERFORMANCE']);

        app(PublishingService::class)->processDue();

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/ig1/media')
            && json_decode($r['trial_params'], true) === ['graduation_strategy' => 'SS_PERFORMANCE']);
    }

    public function test_story_ignores_collaborators_and_location(): void
    {
        Http::fake([
            '*/ig1/media_publish' => Http::response(['id' => 'm8']),
            '*/ig1/media' => Http::response(['id' => 'c8']),
            '*/c8*' => Http::response(['status_code' => 'FINISHED']),
            '*/m8*' => Http::response([]),
        ]);
        $this->makePublication('story', ['image'], ['collaborators' => ['x1'], 'location_id' => '999']);

        app(PublishingService::class)->processDue();

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/ig1/media')
            && ! isset($r['collaborators']) && ! isset($r['location_id']));
    }

    public function test_story_sends_mentions_without_position_and_no_caption(): void
    {
        Http::fake([
            '*/ig1/media_publish' => Http::response(['id' => 's9']),
            '*/ig1/media' => Http::response(['id' => 'c1']),
            '*' => Http::response(['status_code' => 'FINISHED', 'permalink' => 'x']),
        ]);
        $p = $this->makePublication('story', ['image'], ['mentions' => ['amigo']]);

        app(PublishingService::class)->processDue();

        $this->assertSame(Publication::STATUS_PUBLISHED, $p->fresh()->status);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/ig1/media')
            && $r['media_type'] === 'STORIES'
            && json_decode($r['user_tags'], true) === [['username' => 'amigo']]
            && ! isset($r['caption']));
    }

    public function test_invalid_mention_is_dropped_and_others_are_kept(): void
    {
        Http::fake(function (Request $r) {
            if (str_ends_with($r->url(), '/ig1/media_publish')) {
                return Http::response(['id' => 's1']);
            }
            if (str_ends_with($r->url(), '/ig1/media')) {
                return str_contains($r['user_tags'] ?? '', 'naoexiste')
                    ? Http::response(['error' => ['message' => 'Invalid user id', 'code' => 100]], 400)
                    : Http::response(['id' => 'c1']);
            }

            return Http::response(['status_code' => 'FINISHED', 'permalink' => 'x']);
        });
        $p = $this->makePublication('story', ['image'], ['mentions' => ['amigo', 'naoexiste', 'parceiro']]);

        app(PublishingService::class)->processDue();

        $p->refresh();
        $this->assertSame(Publication::STATUS_PUBLISHED, $p->status);
        $this->assertSame(['amigo', 'parceiro'], $p->mentions);
        $this->assertSame(['naoexiste'], $p->skipped_mentions);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/ig1/media')
            && json_decode($r['user_tags'] ?? '[]', true) === [['username' => 'amigo'], ['username' => 'parceiro']]);
    }

    public function test_image_scheduled_in_future_is_not_touched(): void
    {
        Http::fake();
        $p = $this->makePublication('post', ['image'], ['scheduled_at' => now()->addMinutes(10)]);

        app(PublishingService::class)->processDue();

        $this->assertSame(Publication::STATUS_SCHEDULED, $p->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_reel_is_prepared_early_and_published_when_ready_and_on_time(): void
    {
        $status = 'IN_PROGRESS';
        Http::fake(function (Request $r) use (&$status) {
            return match (true) {
                str_ends_with($r->url(), '/ig1/media_publish') => Http::response(['id' => 'r1']),
                str_ends_with($r->url(), '/ig1/media') => Http::response(['id' => 'c1']),
                str_contains($r->url(), '/c1') => Http::response(['status_code' => $status]),
                default => Http::response(['permalink' => 'https://instagram.com/reel/x']),
            };
        });
        $p = $this->makePublication('reel', ['video'], ['scheduled_at' => now()->addMinutes(10)]);
        $service = app(PublishingService::class);

        // 10 min antes: cria o container e espera o processamento
        $service->processDue();
        $p->refresh();
        $this->assertSame(Publication::STATUS_PROCESSING, $p->status);
        $this->assertSame('c1', $p->container_id);

        // Processado, mas ainda antes do horário: não publica
        $status = 'FINISHED';
        $service->processDue();
        $this->assertSame(Publication::STATUS_PROCESSING, $p->fresh()->status);

        // No horário: publica
        $this->travel(11)->minutes();
        $service->processDue();
        $this->assertSame(Publication::STATUS_PUBLISHED, $p->fresh()->status);

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/ig1/media')
            && $r['media_type'] === 'REELS' && $r['share_to_feed'] === 'true' && ! isset($r['user_tags']));
    }

    public function test_carousel_creates_children_then_parent(): void
    {
        $created = 0;
        Http::fake(function (Request $r) use (&$created) {
            if (str_ends_with($r->url(), '/ig1/media_publish')) {
                return Http::response(['id' => 'car1']);
            }
            if (str_ends_with($r->url(), '/ig1/media')) {
                $created++;

                return Http::response(['id' => 'c'.$created]);
            }

            return Http::response(['status_code' => 'FINISHED', 'permalink' => 'x']);
        });
        $p = $this->makePublication('carousel', ['image', 'video', 'image'], ['mentions' => ['amigo']]);

        app(PublishingService::class)->processDue();

        $p->refresh();
        $this->assertSame(Publication::STATUS_PUBLISHED, $p->status);
        $this->assertSame('c4', $p->container_id);
        $this->assertSame(['c1', 'c2', 'c3'], $p->items->pluck('container_id')->all());

        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/ig1/media')
            && ($r['media_type'] ?? null) === 'CAROUSEL' && $r['children'] === 'c1,c2,c3' && $r['caption'] === 'Legenda #sg');
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/ig1/media')
            && ($r['media_type'] ?? null) === 'VIDEO' && $r['is_carousel_item'] === 'true');
        // Marcação só na primeira imagem
        Http::assertSent(fn (Request $r) => ($r['is_carousel_item'] ?? null) === 'true' && isset($r['user_tags'])
            && str_ends_with($r['image_url'] ?? '', 'f0.jpg'));
    }

    public function test_media_error_fails_without_retry(): void
    {
        Http::fake([
            '*/ig1/media' => Http::response(['id' => 'c1']),
            '*/c1*' => Http::response(['status_code' => 'ERROR', 'status' => 'Error: invalid aspect ratio']),
        ]);
        $p = $this->makePublication('post', ['image']);

        app(PublishingService::class)->processDue();

        $p->refresh();
        $this->assertSame(Publication::STATUS_FAILED, $p->status);
        $this->assertStringContainsString('invalid aspect ratio', $p->error);
        $this->assertNull($p->container_id);
    }

    public function test_transient_error_retries_then_fails(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Erro temporário', 'code' => 2]], 500)]);
        $p = $this->makePublication('post', ['image']);
        $service = app(PublishingService::class);

        $service->processDue();
        $this->assertSame(Publication::STATUS_PROCESSING, $p->fresh()->status);
        $this->assertSame(1, $p->fresh()->attempts);

        $service->processDue();
        $service->processDue();
        $this->assertSame(Publication::STATUS_FAILED, $p->fresh()->status);
    }

    public function test_expired_token_fails_and_flags_account(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'expired', 'code' => 190]], 400)]);
        $p = $this->makePublication('post', ['image']);

        app(PublishingService::class)->processDue();

        $this->assertSame(Publication::STATUS_FAILED, $p->fresh()->status);
        $this->assertSame(InstagramAccount::STATUS_NEEDS_RECONNECT, $this->account->fresh()->status);
    }

    public function test_rate_limit_keeps_publication_for_later(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'limit', 'code' => 4]], 400)]);
        $p = $this->makePublication('post', ['image']);

        app(PublishingService::class)->processDue();

        $p->refresh();
        $this->assertSame(Publication::STATUS_PROCESSING, $p->status);
        $this->assertSame(0, $p->attempts);
    }

    public function test_cron_registers_publishing_task(): void
    {
        Http::fake();
        $this->artisan('app:cron')->expectsOutputToContain('publicacoes')->assertSuccessful();
    }
}
