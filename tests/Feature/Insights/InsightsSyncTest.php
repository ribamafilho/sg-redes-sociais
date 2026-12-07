<?php

namespace Tests\Feature\Insights;

use App\Models\User;
use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Insights\Models\AccountMetric;
use App\Modules\Insights\Models\Media;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class InsightsSyncTest extends TestCase
{
    use RefreshDatabase;

    private InstagramAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['meta.graph_version' => 'v26.0']);
        $this->account = InstagramAccount::create([
            'ig_user_id' => 'ig1', 'username' => 'sg', 'page_id' => 'p', 'access_token' => 'tok',
        ]);
    }

    private function fakeGraph(): void
    {
        Http::fake([
            'graph.facebook.com/v26.0/ig1/insights*' => Http::response(['data' => [
                ['name' => 'reach', 'period' => 'day', 'total_value' => ['value' => 300]],
                ['name' => 'views', 'period' => 'day', 'total_value' => ['value' => 900]],
            ]]),
            'graph.facebook.com/v26.0/ig1/media*' => Http::response(['data' => [
                ['id' => 'm1', 'media_type' => 'VIDEO', 'media_product_type' => 'REELS', 'caption' => 'Reel novo',
                    'timestamp' => now()->subDay()->toIso8601String(), 'like_count' => 40, 'comments_count' => 5, 'permalink' => 'https://instagram.com/p/m1'],
                ['id' => 'm2', 'media_type' => 'IMAGE', 'media_product_type' => 'FEED', 'caption' => 'Post antigo',
                    'timestamp' => now()->subDays(60)->toIso8601String(), 'like_count' => 10, 'comments_count' => 1],
            ], 'paging' => ['cursors' => ['after' => 'x']]]),
            'graph.facebook.com/v26.0/ig1/stories*' => Http::response(['data' => [
                ['id' => 's1', 'media_type' => 'IMAGE', 'timestamp' => now()->subHours(3)->toIso8601String()],
            ]]),
            'graph.facebook.com/v26.0/m1/insights*' => Http::response(['data' => [
                ['name' => 'reach', 'values' => [['value' => 1200]]],
                ['name' => 'total_interactions', 'values' => [['value' => 60]]],
                ['name' => 'ig_reels_avg_watch_time', 'values' => [['value' => 8300]]],
            ]]),
            'graph.facebook.com/v26.0/s1/insights*' => Http::response(['error' => ['message' => 'Not enough viewers', 'code' => 10]], 400),
            'graph.facebook.com/v26.0/ig1*' => Http::response(['username' => 'sg', 'followers_count' => 1520, 'media_count' => 80]),
        ]);
    }

    public function test_sync_stores_account_media_and_story_data(): void
    {
        $this->fakeGraph();

        $this->artisan('instagram:sync-insights', ['--account-days' => 2, '--media-days' => 7])->assertSuccessful();

        $this->account->refresh();
        $this->assertSame(1520, (int) $this->account->followers_count);
        $this->assertNotNull($this->account->last_synced_at);

        // 2 dias x 2 métricas + seguidores de hoje
        $this->assertSame(5, AccountMetric::count());
        $this->assertSame(300, AccountMetric::where('metric', 'reach')->where('date', today()->toDateString())->value('value'));

        $reel = Media::with('metrics')->where('ig_media_id', 'm1')->sole();
        $this->assertTrue($reel->isReel());
        $this->assertSame(1200.0, $reel->metric('reach'));
        $this->assertSame(8300.0, $reel->metric('ig_reels_avg_watch_time'));

        // Post antigo é salvo, mas sem buscar insights (fora do intervalo)
        $old = Media::where('ig_media_id', 'm2')->sole();
        $this->assertNull($old->insights_synced_at);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/m2/insights'));

        // Story sem visualizações suficientes não interrompe a coleta
        $this->assertSame('STORY', Media::where('ig_media_id', 's1')->value('media_product_type'));
        $result = app(\App\Modules\Insights\Services\InsightsSyncService::class)->sync($this->account->fresh(), 1, 7);
        $this->assertSame([], $result['errors']);

        Http::assertSent(fn ($r) => str_contains($r->url(), '/ig1/insights') && $r['metric_type'] === 'total_value' && $r['access_token'] === 'tok');
        Http::assertSent(fn ($r) => str_contains($r->url(), '/m1/insights') && str_contains($r['metric'], 'reels_skip_rate'));
    }

    public function test_running_sync_twice_updates_instead_of_duplicating(): void
    {
        $this->fakeGraph();

        $this->artisan('instagram:sync-insights', ['--account-days' => 2])->assertSuccessful();
        $this->artisan('instagram:sync-insights', ['--account-days' => 2])->assertSuccessful();

        $this->assertSame(5, AccountMetric::count());
        $this->assertSame(3, Media::count());
    }

    public function test_expired_token_marks_account_for_reconnect(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Session has expired', 'code' => 190]], 400)]);

        $this->artisan('instagram:sync-insights')->assertFailed();

        $this->assertSame(InstagramAccount::STATUS_NEEDS_RECONNECT, $this->account->fresh()->status);
        $this->assertSame(0, Media::count());

        // Conta marcada para reconectar não é mais coletada
        $this->artisan('instagram:sync-insights')->expectsOutput('Nenhuma conta ativa para sincronizar.');
    }

    public function test_rate_limit_stops_sync_without_disabling_account(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Application request limit reached', 'code' => 4]], 400)]);

        $this->artisan('instagram:sync-insights')->assertSuccessful();

        $account = $this->account->fresh();
        $this->assertSame(InstagramAccount::STATUS_ACTIVE, $account->status);
        $this->assertSame('Application request limit reached', $account->last_error);
    }

    public function test_dashboard_shows_collected_data(): void
    {
        $this->fakeGraph();
        $this->artisan('instagram:sync-insights');

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('@sg')
            ->assertSee('Reel novo')
            ->assertSee('1.200')
            ->assertSee('Contas alcançadas');
    }

    public function test_dashboard_redirects_to_accounts_when_none_connected(): void
    {
        $this->account->delete();

        $this->actingAs(User::factory()->create())
            ->get(route('dashboard'))
            ->assertRedirect(route('accounts.index'));
    }

    public function test_manual_sync_button(): void
    {
        $this->fakeGraph();

        $this->actingAs(User::factory()->create())
            ->post(route('insights.sync', $this->account))
            ->assertRedirect(route('dashboard', ['conta' => $this->account->id]))
            ->assertSessionMissing('error'); // story sem visualizações suficientes não é aviso

        $this->assertSame(2, Media::where('media_product_type', '!=', 'STORY')->count());
    }

    public function test_schedule_is_registered(): void
    {
        $this->artisan('schedule:list')
            ->expectsOutputToContain('app:cron')
            ->assertSuccessful();
    }
}
