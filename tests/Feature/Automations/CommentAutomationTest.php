<?php

namespace Tests\Feature\Automations;

use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Automations\Models\AutomationSetting;
use App\Modules\Automations\Models\CommentAction;
use App\Modules\Automations\Models\CommentRule;
use App\Modules\System\Models\SystemAlert;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CommentAutomationTest extends TestCase
{
    use RefreshDatabase;

    private InstagramAccount $account;

    private AutomationSetting $settings;

    protected function setUp(): void
    {
        parent::setUp();
        config(['meta.graph_version' => 'v26.0']);
        Carbon::setTestNow(Carbon::parse('2026-12-08 14:00', config('app.timezone')));
        $this->account = InstagramAccount::create(['ig_user_id' => 'ig1', 'username' => 'sgprotecao', 'page_id' => 'page1', 'access_token' => 'tok', 'status' => 'active']);
        $this->settings = AutomationSetting::current();
        $this->settings->update(['comments_enabled' => true, 'comments_enabled_at' => now()->subHour(), 'reply_min_minutes' => 5, 'reply_max_minutes' => 10]);
        CommentRule::create(['name' => 'Agradecer', 'replies' => ['Valeu {nome}!'], 'active' => true, 'position' => 0]);
        CommentRule::create(['name' => 'Cotação', 'keywords' => ['preço', 'cotação'], 'replies' => ['Oi {nome}, te chamei no Direct!', 'Te mandei mensagem, {nome}!'], 'private_reply' => 'Oi {nome}! Qual o seu carro?', 'active' => true, 'position' => 1]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function comment(string $id, string $user, string $text, string $ago = '10 minutes', array $replies = []): array
    {
        return ['id' => $id, 'text' => $text, 'username' => $user, 'timestamp' => now()->sub($ago)->utc()->format('Y-m-d\TH:i:sO'),
            'from' => ['id' => 'u_'.$user, 'username' => $user], 'replies' => ['data' => $replies]];
    }

    private function fakeFeed(array $comments, int $count = null): void
    {
        Http::fake([
            '*/ig1/media*' => Http::response(['data' => [
                ['id' => 'm1', 'timestamp' => now()->subDay()->toIso8601String(), 'comments_count' => $count ?? count($comments), 'permalink' => 'https://instagram.com/p/m1'],
                ['id' => 'old', 'timestamp' => now()->subDays(30)->toIso8601String(), 'comments_count' => 9],
            ]]),
            '*/m1/comments*' => Http::response(['data' => $comments]),
            '*' => Http::response(['id' => 'ok', 'success' => true]),
        ]);
    }

    public function test_new_comments_are_queued_with_the_right_rule_and_a_human_delay(): void
    {
        $this->fakeFeed([
            $this->comment('c1', 'maria', 'Qual o PREÇO pra moto?'),
            $this->comment('c2', 'joao', 'Top demais'),
            $this->comment('c3', 'sgprotecao', 'Obrigado a todos'),
            $this->comment('c4', 'ana', 'preço?', '3 hours'),
            $this->comment('c5', 'bia', 'cotação', '5 minutes', [['username' => 'sgprotecao']]),
        ]);

        $this->artisan('automations:run')->assertSuccessful();

        $maria = CommentAction::firstWhere('comment_id', 'c1');
        $this->assertSame('Cotação', $maria->rule->name);
        $this->assertSame(CommentAction::PENDING, $maria->status);
        $this->assertContains($maria->reply_text, ['Oi maria, te chamei no Direct!', 'Te mandei mensagem, maria!']);
        $this->assertSame('Oi maria! Qual o seu carro?', $maria->private_text);
        $this->assertTrue($maria->due_at->between(now()->addMinutes(5), now()->addMinutes(10)));

        $this->assertSame('Agradecer', CommentAction::firstWhere('comment_id', 'c2')->rule->name, 'regra genérica fica por último');
        $joaoDue = CommentAction::firstWhere('comment_id', 'c2')->due_at;
        $this->assertGreaterThanOrEqual(90, abs($joaoDue->diffInSeconds($maria->due_at)), 'respostas nunca saem coladas');

        $this->assertNull(CommentAction::firstWhere('comment_id', 'c3'), 'comentário da própria conta é ignorado');
        $this->assertNull(CommentAction::firstWhere('comment_id', 'c4'), 'comentário de antes de ligar é ignorado');
        $this->assertSame(CommentAction::SKIPPED, CommentAction::firstWhere('comment_id', 'c5')->status, 'já respondido à mão');
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/old/comments'));
    }

    public function test_unchanged_comment_count_is_not_read_again(): void
    {
        $this->fakeFeed([$this->comment('c1', 'maria', 'preço')]);
        $this->artisan('automations:run');
        Cache::forget('automacoes:leitura-comentarios:'.$this->account->id);
        $this->artisan('automations:run');

        Http::assertSentCount(2 + 1 + 0); // 1ª rodada: mídia + comentários; 2ª: só a lista de mídia
    }

    public function test_due_reply_is_sent_with_private_message(): void
    {
        $this->fakeFeed([$this->comment('c1', 'maria', 'cotação')]);
        $this->artisan('automations:run');
        Carbon::setTestNow(now()->addMinutes(11));

        $this->artisan('automations:run')->assertSuccessful();

        $action = CommentAction::firstWhere('comment_id', 'c1');
        $this->assertSame(CommentAction::DONE, $action->status);
        $this->assertNull($action->error);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/c1/replies') && $r['message'] === $action->reply_text);
        Http::assertSent(fn (Request $r) => str_ends_with($r->url(), '/page1/messages')
            && json_decode($r['recipient'], true) === ['comment_id' => 'c1']
            && json_decode($r['message'], true)['text'] === 'Oi maria! Qual o seu carro?');
        $this->assertSame(1, $action->rule->fresh()->uses);
    }

    public function test_hourly_limit_and_quiet_hours_hold_replies(): void
    {
        $this->settings->update(['hourly_limit' => 1]);
        $this->fakeFeed([$this->comment('c1', 'maria', 'oi'), $this->comment('c2', 'joao', 'show')]);
        $this->artisan('automations:run');
        Carbon::setTestNow(now()->addMinutes(20));
        $this->artisan('automations:run');

        $this->assertSame(1, CommentAction::where('status', CommentAction::DONE)->count());
        $this->assertSame(1, CommentAction::where('status', CommentAction::PENDING)->count());

        $this->settings->update(['hourly_limit' => 10, 'quiet_start' => 14, 'quiet_end' => 16]);
        $this->artisan('automations:run');
        $this->assertSame(1, CommentAction::where('status', CommentAction::PENDING)->count(), 'nada sai no horário de silêncio');
    }

    public function test_comment_in_quiet_hours_is_scheduled_after_it(): void
    {
        $this->settings->update(['quiet_start' => 13, 'quiet_end' => 16]);
        $this->fakeFeed([$this->comment('c1', 'maria', 'oi')]);
        $this->artisan('automations:run');

        $due = CommentAction::sole()->due_at->timezone(config('app.timezone'));
        $this->assertSame(16, (int) $due->format('G'));
    }

    public function test_reply_is_skipped_if_owner_answered_first(): void
    {
        Http::fake([
            '*/ig1/media*' => Http::response(['data' => [['id' => 'm1', 'timestamp' => now()->subDay()->toIso8601String(), 'comments_count' => 1]]]),
            '*/m1/comments*' => Http::response(['data' => [$this->comment('c1', 'maria', 'oi')]]),
            '*/c1?*' => Http::response(['id' => 'c1', 'replies' => ['data' => [['username' => 'SGprotecao']]]]),
            '*' => Http::response(['id' => 'ok']),
        ]);
        $this->artisan('automations:run');
        Carbon::setTestNow(now()->addMinutes(15));

        $this->artisan('automations:run');

        $this->assertSame(CommentAction::SKIPPED, CommentAction::sole()->status);
        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), '/replies') && $r->method() === 'POST');
    }

    public function test_once_per_user_per_post(): void
    {
        $this->fakeFeed([$this->comment('c1', 'maria', 'oi'), $this->comment('c2', 'maria', 'preço?', '8 minutes')]);
        $this->artisan('automations:run');

        $this->assertSame(1, CommentAction::where('status', CommentAction::PENDING)->count());
        $this->assertSame(CommentAction::SKIPPED, CommentAction::firstWhere('comment_id', 'c2')->status);
    }

    public function test_missing_permission_raises_alert(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => '(#10) Application does not have permission for this action', 'code' => 10]], 400)]);
        $this->artisan('automations:run')->assertSuccessful();

        $this->assertTrue(SystemAlert::where('key', 'automacoes:permissao-comentarios')->exists());
    }

    public function test_nothing_runs_while_disabled_or_meta_usage_is_high(): void
    {
        $this->settings->update(['comments_enabled' => false]);
        Http::fake();
        $this->artisan('automations:run');
        Http::assertNothingSent();

        $this->settings->update(['comments_enabled' => true]);
        Cache::put('meta:usage', ['percent' => 90, 'at' => now()->getTimestamp()], 3600);
        $this->artisan('automations:run');
        Http::assertNothingSent();
    }
}
