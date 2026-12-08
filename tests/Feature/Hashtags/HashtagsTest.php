<?php

namespace Tests\Feature\Hashtags;

use App\Models\User;
use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Hashtags\Models\Hashtag;
use App\Modules\Hashtags\Models\HashtagMedia;
use App\Modules\Hashtags\Models\HashtagQuery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class HashtagsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['meta.graph_version' => 'v26.0']);
        InstagramAccount::create(['ig_user_id' => 'ig1', 'username' => 'sg', 'page_id' => 'p', 'access_token' => 'tok']);
        $this->actingAs(User::factory()->create());
    }

    private function fakeMeta(): void
    {
        Http::fake([
            '*/ig_hashtag_search*' => Http::response(['data' => [['id' => 'h123']]]),
            '*/h123/top_media*' => Http::response(['data' => [
                ['id' => 'm1', 'media_type' => 'VIDEO', 'caption' => 'Reel viral', 'permalink' => 'https://instagram.com/p/m1', 'timestamp' => now()->subDays(2)->toIso8601String(), 'like_count' => 900, 'comments_count' => 40],
                ['id' => 'm2', 'media_type' => 'IMAGE', 'caption' => 'Foto', 'permalink' => 'https://instagram.com/p/m2', 'timestamp' => now()->subDays(3)->toIso8601String(), 'comments_count' => 3],
            ]]),
            '*/h123/recent_media*' => Http::response(['data' => [
                ['id' => 'm1', 'media_type' => 'VIDEO', 'timestamp' => now()->subDays(2)->toIso8601String(), 'like_count' => 950, 'comments_count' => 41],
                ['id' => 'm3', 'media_type' => 'IMAGE', 'caption' => 'Agora', 'timestamp' => now()->subHours(3)->toIso8601String(), 'like_count' => 5, 'comments_count' => 0],
            ]]),
        ]);
    }

    public function test_adding_hashtag_collects_top_and_recent_posts(): void
    {
        $this->fakeMeta();

        $this->post(route('hashtags.store'), ['names' => '#ProtecaoVeicular'])
            ->assertRedirect(route('hashtags.index'))
            ->assertSessionHas('status', '1 hashtag adicionada.');

        $tag = Hashtag::sole();
        $this->assertSame('protecaoveicular', $tag->name);
        $this->assertSame('h123', $tag->ig_hashtag_id);
        $this->assertSame(3, HashtagMedia::count());
        // Post que apareceu nos destaques continua como destaque, com números atualizados
        $m1 = HashtagMedia::where('ig_media_id', 'm1')->sole();
        $this->assertSame('top', $m1->source);
        $this->assertSame(950, (int) $m1->like_count);
        $this->assertNull(HashtagMedia::where('ig_media_id', 'm2')->value('like_count'));
        $this->assertSame(['protecaoveicular'], Hashtag::usedThisWeek());

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'ig_hashtag_search') && $r['q'] === 'protecaoveicular' && $r['user_id'] === 'ig1');

        $this->get(route('hashtags.index'))->assertOk()->assertSee('Reel viral')->assertSee('1 de 30');
        $this->get(route('hashtags.index', ['ver' => 'recentes']))->assertOk()->assertSee('Agora');
    }

    public function test_weekly_limit_blocks_new_hashtags(): void
    {
        foreach (range(1, 29) as $i) {
            HashtagQuery::create(['name' => "tag{$i}", 'queried_at' => now()->subDays(2)]);
        }

        $this->post(route('hashtags.store'), ['names' => '#nova1 #nova2'])->assertSessionHasErrors('names');
        $this->assertSame(0, Hashtag::count());

        // Consultas com mais de 7 dias não contam
        HashtagQuery::query()->update(['queried_at' => now()->subDays(8)]);
        $this->fakeMeta();
        $this->post(route('hashtags.store'), ['names' => '#nova1 #nova2'])->assertSessionHasNoErrors();
    }

    public function test_missing_permission_is_explained(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => '(#10) Application does not have permission for this action', 'code' => 10]], 400)]);

        $this->post(route('hashtags.store'), ['names' => 'seguroauto'])
            ->assertSessionHas('status', fn ($s) => str_contains($s, 'quando a Meta aprovar'))
            ->assertSessionMissing('error');
        $this->assertSame(Hashtag::STATUS_BLOCKED, Hashtag::sole()->status);

        $this->get(route('hashtags.index'))->assertOk()
            ->assertSee('A Meta precisa aprovar a busca por hashtag')
            ->assertSee('Instagram Public Content Access')
            ->assertDontSee('(#10)');
    }

    public function test_invalid_names_and_daily_command(): void
    {
        $this->post(route('hashtags.store'), ['names' => '#ok #não-pode'])->assertSessionHasErrors('names');

        $this->fakeMeta();
        Hashtag::create(['name' => 'protecaoveicular']);
        $this->artisan('instagram:sync-hashtags')->assertSuccessful();
        $this->assertSame(Hashtag::STATUS_ACTIVE, Hashtag::sole()->status);
    }
}
