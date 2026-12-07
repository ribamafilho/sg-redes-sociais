<?php

namespace Tests\Feature\Accounts;

use App\Models\User;
use App\Modules\Accounts\Models\InstagramAccount;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MetaConnectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['meta.app_id' => '123', 'meta.app_secret' => 'segredo', 'meta.graph_version' => 'v26.0']);
        $this->actingAs(User::factory()->create());
    }

    public function test_connect_redirects_to_meta_with_state_and_scopes(): void
    {
        $response = $this->post(route('accounts.connect'));

        $state = session('meta_oauth_state');
        $this->assertNotEmpty($state);
        $location = $response->headers->get('Location');
        $this->assertStringStartsWith('https://www.facebook.com/v26.0/dialog/oauth?', $location);
        $this->assertStringContainsString('state='.$state, $location);
        $this->assertStringContainsString('instagram_manage_insights', urldecode($location));
    }

    public function test_connect_uses_config_id_when_set(): void
    {
        config(['meta.config_id' => '999']);
        $location = $this->post(route('accounts.connect'))->headers->get('Location');

        $this->assertStringContainsString('config_id=999', $location);
        $this->assertStringNotContainsString('scope=', $location);
    }

    public function test_connect_requires_app_credentials(): void
    {
        config(['meta.app_id' => null]);
        $this->post(route('accounts.connect'))
            ->assertRedirect(route('accounts.index'))
            ->assertSessionHas('error');
    }

    public function test_callback_rejects_invalid_state(): void
    {
        $this->withSession(['meta_oauth_state' => 'certo'])
            ->get(route('accounts.callback', ['state' => 'errado', 'code' => 'x']))
            ->assertRedirect(route('accounts.index'))
            ->assertSessionHas('error');

        $this->assertDatabaseCount('instagram_accounts', 0);
    }

    public function test_callback_stores_account_with_encrypted_page_token(): void
    {
        Http::fake([
            'graph.facebook.com/v26.0/oauth/access_token*' => Http::sequence()
                ->push(['access_token' => 'curto'])
                ->push(['access_token' => 'longo', 'expires_in' => 5184000]),
            'graph.facebook.com/v26.0/me/accounts*' => Http::response(['data' => [
                ['id' => 'page1', 'name' => 'SG Proteção', 'access_token' => 'token-da-pagina',
                    'instagram_business_account' => ['id' => 'ig1', 'username' => 'sg', 'followers_count' => 1500]],
                ['id' => 'page2', 'name' => 'Sem Instagram', 'access_token' => 'outro'],
            ]]),
        ]);

        $this->withSession(['meta_oauth_state' => 'abc'])
            ->get(route('accounts.callback', ['state' => 'abc', 'code' => 'codigo']))
            ->assertRedirect(route('accounts.index'))
            ->assertSessionHas('status', 'Conta conectada: @sg.');

        $account = InstagramAccount::sole();
        $this->assertSame('ig1', $account->ig_user_id);
        $this->assertSame('token-da-pagina', $account->access_token);
        $this->assertSame(1500, (int) $account->followers_count);
        $this->assertNotSame('token-da-pagina', DB::table('instagram_accounts')->value('access_token'));

        Http::assertSent(fn ($r) => str_contains($r->url(), 'fb_exchange_token=curto'));
    }

    public function test_callback_shows_error_when_no_instagram_account(): void
    {
        Http::fake([
            '*/oauth/access_token*' => Http::response(['access_token' => 't']),
            '*/me/accounts*' => Http::response(['data' => []]),
        ]);

        $this->withSession(['meta_oauth_state' => 'abc'])
            ->get(route('accounts.callback', ['state' => 'abc', 'code' => 'c']))
            ->assertSessionHas('error');
    }

    public function test_callback_handles_meta_error(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Code expired', 'code' => 100]], 400)]);

        $this->withSession(['meta_oauth_state' => 'abc'])
            ->get(route('accounts.callback', ['state' => 'abc', 'code' => 'c']))
            ->assertSessionHas('error', 'A Meta recusou a conexão: Code expired');
    }

    public function test_accounts_page_lists_accounts(): void
    {
        InstagramAccount::create(['ig_user_id' => 'ig1', 'username' => 'sg', 'page_id' => 'p', 'access_token' => 't']);

        $this->get(route('accounts.index'))->assertOk()->assertSee('@sg');
    }
}
