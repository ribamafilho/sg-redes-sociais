<?php

namespace Tests\Feature\Competitors;

use App\Models\User;
use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Competitors\Models\Competitor;
use App\Modules\Competitors\Models\CompetitorMedia;
use App\Modules\Competitors\Models\CompetitorSnapshot;
use App\Modules\Competitors\Services\CompetitorAnalytics;
use App\Support\Cron\CronRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CompetitorsTest extends TestCase
{
    use RefreshDatabase;

    private InstagramAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['meta.graph_version' => 'v26.0']);
        $this->account = InstagramAccount::create(['ig_user_id' => 'ig1', 'username' => 'sgprotecao', 'page_id' => 'p', 'access_token' => 'tok']);
        $this->actingAs(User::factory()->create());
    }

    private function discovery(string $username, int $followers, array $media = []): array
    {
        return ['business_discovery' => [
            'id' => 'id_'.$username, 'username' => $username, 'name' => ucfirst($username), 'followers_count' => $followers,
            'follows_count' => 10, 'media_count' => 100, 'profile_picture_url' => 'https://cdn/x.jpg',
            'media' => ['data' => $media],
        ], 'id' => 'ig1'];
    }

    private function igPost(string $id, string $when, int $likes, int $comments, string $type = 'IMAGE', string $product = 'FEED', ?int $views = null): array
    {
        return array_filter([
            'id' => $id, 'media_type' => $type, 'media_product_type' => $product, 'timestamp' => $when,
            'like_count' => $likes, 'comments_count' => $comments, 'permalink' => "https://instagram.com/p/{$id}",
            'caption' => "Post {$id}", 'view_count' => $views,
        ], fn ($v) => $v !== null);
    }

    public function test_adding_competitor_collects_profile_and_posts(): void
    {
        Http::fake(['*' => Http::response($this->discovery('rival', 5000, [
            $this->igPost('r1', now()->subDays(2)->toIso8601String(), 200, 20, 'VIDEO', 'REELS', 9000),
            $this->igPost('r2', now()->subDays(3)->toIso8601String(), 100, 5, 'CAROUSEL_ALBUM'),
        ]))]);

        $this->post(route('competitors.store'), ['usernames' => '@Rival'])
            ->assertRedirect(route('competitors.index'))
            ->assertSessionHas('status', '1 perfil adicionado.');

        $rival = Competitor::where('username', 'rival')->sole();
        $this->assertSame(Competitor::STATUS_ACTIVE, $rival->status);
        $this->assertSame(5000, (int) $rival->followers_count);
        $this->assertSame(2, CompetitorMedia::count());
        $this->assertSame(9000, (int) CompetitorMedia::where('ig_media_id', 'r1')->value('view_count'));
        $this->assertSame(1, CompetitorSnapshot::where('competitor_id', $rival->id)->count());

        Http::assertSent(fn (Request $r) => str_contains($r->url(), '/ig1')
            && str_contains($r['fields'], 'business_discovery.username(rival)')
            && str_contains($r['fields'], 'view_count')
            && $r['access_token'] === 'tok');

        $this->get(route('competitors.index'))->assertOk()->assertSee('@rival')->assertSee('Comparativo');
        $this->get(route('competitors.show', $rival))->assertOk()->assertSee('Posts recentes')->assertSee('Post r1');
    }

    public function test_profile_not_found_is_reported(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Invalid user id', 'code' => 110, 'error_subcode' => 2207013]], 400)]);

        $this->post(route('competitors.store'), ['usernames' => 'perfilpessoal'])
            ->assertSessionHas('error', fn ($e) => str_contains($e, 'conta comercial ou de criador'));

        $this->assertSame(Competitor::STATUS_NOT_FOUND, Competitor::where('username', 'perfilpessoal')->value('status'));
    }

    public function test_retries_without_view_count_when_not_supported(): void
    {
        Http::fake(function (Request $r) {
            return str_contains($r['fields'], 'view_count')
                ? Http::response(['error' => ['message' => '(#100) Tried accessing nonexisting field (view_count)', 'code' => 100]], 400)
                : Http::response($this->discovery('rival', 800, [$this->igPost('a', now()->toIso8601String(), 1, 1)]));
        });

        $this->post(route('competitors.store'), ['usernames' => 'rival']);

        $this->assertSame(Competitor::STATUS_ACTIVE, Competitor::where('username', 'rival')->value('status'));
        $this->assertSame(1, CompetitorMedia::count());
    }

    public function test_post_time_is_stored_in_brasilia_time(): void
    {
        Http::fake(['*' => Http::response($this->discovery('rival', 800, [$this->igPost('t', '2026-12-01T22:00:00+0000', 1, 1)]))]);

        $this->post(route('competitors.store'), ['usernames' => 'rival']);

        $this->assertSame('2026-12-01 19:00', CompetitorMedia::sole()->posted_at->timezone(config('app.timezone'))->format('Y-m-d H:i'));
    }

    public function test_invalid_and_too_many_usernames(): void
    {
        $this->post(route('competitors.store'), ['usernames' => 'nome com espaço!!'])->assertSessionHasErrors('usernames');

        foreach (range(1, Competitor::MAX) as $i) {
            Competitor::create(['username' => "c{$i}"]);
        }
        $this->post(route('competitors.store'), ['usernames' => 'mais1'])->assertSessionHasErrors('usernames');
    }

    public function test_command_syncs_own_account_and_rivals(): void
    {
        Http::fake(function (Request $r) {
            preg_match('/username\(([^)]+)\)/', $r['fields'], $m);

            return Http::response($this->discovery($m[1], 1000));
        });
        Competitor::create(['username' => 'rival']);

        $this->artisan('instagram:sync-competitors')->assertSuccessful();

        $own = Competitor::where('username', 'sgprotecao')->sole();
        $this->assertTrue($own->isOwn());
        $this->assertSame(Competitor::STATUS_ACTIVE, $own->status);
        $this->assertSame(Competitor::STATUS_ACTIVE, Competitor::where('username', 'rival')->value('status'));
        $this->assertArrayHasKey('concorrentes', collect(app(CronRunner::class)->tasks())->keyBy('name')->all());

        // A própria conta não pode ser removida
        $this->delete(route('competitors.destroy', $own))->assertSessionHas('error');
        $this->assertNotNull($own->fresh());
    }

    public function test_analytics_growth_heatmap_and_takeaways(): void
    {
        $own = Competitor::create(['username' => 'sgprotecao', 'instagram_account_id' => $this->account->id, 'followers_count' => 1000, 'status' => 'active']);
        $rival = Competitor::create(['username' => 'rival', 'followers_count' => 2000, 'status' => 'active']);
        CompetitorSnapshot::create(['competitor_id' => $rival->id, 'date' => today()->subDays(10), 'followers_count' => 1900]);
        CompetitorSnapshot::create(['competitor_id' => $rival->id, 'date' => today(), 'followers_count' => 2000]);

        // Duas terças às 19h com bom engajamento, uma segunda às 10h fraca.
        $tz = config('app.timezone');
        $tue = now($tz)->startOfWeek(\Carbon\CarbonInterface::MONDAY)->addDay()->setTime(19, 0); // em pt_BR a semana começa no domingo
        if ($tue->isFuture()) {
            $tue->subWeek();
        }
        foreach ([[$tue, 100, 'REELS'], [$tue->copy()->subWeek(), 80, 'REELS'], [$tue->copy()->subDay()->setTime(10, 0), 10, 'FEED']] as $i => [$when, $likes, $product]) {
            CompetitorMedia::create(['competitor_id' => $rival->id, 'ig_media_id' => "m{$i}", 'media_type' => $product === 'REELS' ? 'VIDEO' : 'IMAGE',
                'media_product_type' => $product, 'posted_at' => $when->copy(), 'like_count' => $likes, 'comments_count' => 0]);
        }
        CompetitorMedia::create(['competitor_id' => $own->id, 'ig_media_id' => 'o1', 'media_type' => 'IMAGE', 'media_product_type' => 'FEED',
            'posted_at' => now()->subDays(2), 'like_count' => 5, 'comments_count' => 0]);

        $a = app(CompetitorAnalytics::class);
        $rival->load('snapshots', 'media');
        $own->load('snapshots', 'media');
        $s = $a->summary($rival, 30);
        $this->assertSame(100, $s['growth']);
        $this->assertSame(5.26, $s['growth_pct']);
        $this->assertSame(2, $s['formats']['reel']);
        $this->assertSame(3.17, $s['engagement']); // (100+80+10)/3/2000

        $posts = $rival->media->each(fn ($m) => $m->setRelation('competitor', $rival));
        $heat = $a->heatmap($posts);
        $this->assertSame('Ter', $heat['best'][0]['day']);
        $this->assertSame('18h–21h', $heat['best'][0]['block']);
        $this->assertCount(1, $heat['best']); // a segunda com 1 post só não conta

        $takeaways = $a->takeaways($a->summary($own, 30), [$s], $heat);
        $this->assertStringContainsString('abaixo da média', $takeaways[0]);
        $this->assertStringContainsString('Ter, 18h–21h', implode(' ', $takeaways));
        $this->assertStringContainsString('@rival', implode(' ', $takeaways));
    }
}
