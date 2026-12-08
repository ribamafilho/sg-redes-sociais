<?php

namespace Tests\Feature\Automations;

use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Automations\Models\AutomationSetting;
use App\Modules\Automations\Models\CommentAction;
use App\Modules\Automations\Models\DmAction;
use App\Modules\Automations\Models\DmConversation;
use App\Modules\Automations\Models\DmFlow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DmAutomationTest extends TestCase
{
    use RefreshDatabase;

    private DmFlow $flow;

    /** Mensagem mais recente de cada conversa, que o teste troca entre as rodadas. */
    private array $inbox = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['meta.graph_version' => 'v26.0']);
        Carbon::setTestNow(Carbon::parse('2026-12-08 14:00', config('app.timezone')));
        InstagramAccount::create(['ig_user_id' => 'ig1', 'username' => 'sgprotecao', 'page_id' => 'page1', 'access_token' => 'tok', 'status' => 'active']);
        AutomationSetting::current()->update(['dm_enabled' => true, 'dm_enabled_at' => now()->subHour(), 'dm_min_seconds' => 30, 'dm_max_seconds' => 60]);
        $this->flow = DmFlow::create(['name' => 'Cotação', 'active' => true, 'keywords' => ['cotação', 'valor'], 'steps' => [
            ['text' => 'Oi {nome}! O que você quer proteger?', 'options' => [['label' => 'Carro', 'next' => 2], ['label' => 'Moto', 'next' => 3], ['label' => 'Agora não', 'next' => 0]]],
            ['text' => 'Qual o modelo e o ano do carro?', 'options' => []],
            ['text' => 'Qual a cilindrada da moto?', 'options' => []],
        ]]);
        Http::fake(function (Request $request) {
            if (str_contains($request->url(), '/page1/conversations')) {
                return Http::response(['data' => array_map(fn ($m) => ['id' => 'conv_'.$m['from']['id'], 'updated_time' => $m['created_time'], 'messages' => ['data' => [$m]]], $this->inbox)]);
            }

            return Http::response(['recipient_id' => 'x', 'message_id' => 'mid']);
        });
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function receive(string $id, string $text, string $from = 'u1', string $username = 'maria', string $ago = '1 minute'): void
    {
        $this->inbox[$from] = ['id' => $id, 'message' => $text, 'from' => ['id' => $from, 'username' => $username], 'created_time' => now()->sub($ago)->utc()->format('Y-m-d\TH:i:sO')];
    }

    private function runLater(int $seconds = 61): void
    {
        $this->artisan('automations:run')->assertSuccessful();
        Carbon::setTestNow(now()->addSeconds($seconds));
        $this->artisan('automations:run')->assertSuccessful();
    }

    private function sentMessages(): array
    {
        return collect(Http::recorded())->map(fn ($pair) => $pair[0])
            ->filter(fn (Request $r) => $r->method() === 'POST' && str_ends_with($r->url(), '/page1/messages'))
            ->map(fn (Request $r) => json_decode($r['message'], true))->values()->all();
    }

    public function test_keyword_starts_flow_and_buttons_move_it_forward(): void
    {
        $this->receive('mid1', 'Boa tarde, quero uma COTAÇÃO');
        $this->runLater();

        $sent = $this->sentMessages();
        $this->assertCount(1, $sent);
        $this->assertSame('Oi maria! O que você quer proteger?', $sent[0]['text']);
        $this->assertSame(['Carro', 'Moto', 'Agora não'], array_column($sent[0]['quick_replies'], 'title'));
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/page1/messages') && json_decode($r['recipient'], true) === ['id' => 'u1']);

        // A última mensagem agora é nossa: nada acontece.
        $this->inbox['u1'] = ['id' => 'mid2', 'message' => 'Oi maria!...', 'from' => ['id' => 'ig1', 'username' => 'sgprotecao'], 'created_time' => now()->utc()->format('Y-m-d\TH:i:sO')];
        $this->runLater();
        $this->assertCount(1, $this->sentMessages());

        $this->receive('mid3', 'moto', ago: '0 seconds');
        $this->runLater();
        $sent = $this->sentMessages();
        $this->assertCount(2, $sent);
        $this->assertSame('Qual a cilindrada da moto?', $sent[1]['text']);
        $this->assertArrayNotHasKey('quick_replies', $sent[1]);
        $this->assertNull(DmConversation::sole()->dm_flow_id, 'etapa sem botões encerra o fluxo');
        $this->assertSame(1, $this->flow->fresh()->uses);
    }

    public function test_unrelated_message_is_left_for_the_team(): void
    {
        $this->receive('mid1', 'Vocês abrem sábado?');
        $this->runLater();

        $this->assertCount(0, $this->sentMessages());
        $this->assertSame(0, DmAction::count());
    }

    public function test_message_from_before_enabling_is_ignored(): void
    {
        $this->receive('mid1', 'cotação', ago: '2 hours');
        $this->runLater();

        $this->assertCount(0, $this->sentMessages());
    }

    public function test_reply_outside_24h_window_is_skipped(): void
    {
        $this->receive('mid1', 'valor');
        $this->artisan('automations:run');
        DmConversation::query()->update(['last_user_message_at' => now()->subHours(25)]);
        Carbon::setTestNow(now()->addMinutes(2));
        $this->artisan('automations:run');

        $this->assertSame(CommentAction::SKIPPED, DmAction::sole()->status);
        $this->assertCount(0, $this->sentMessages());
    }
}
