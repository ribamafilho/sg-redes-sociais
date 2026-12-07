<?php

namespace Tests\Feature;

use App\Modules\Accounts\Models\InstagramAccount;
use App\Support\Cron\CronRunner;
use App\Support\Cron\CronTask;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CronTest extends TestCase
{
    use RefreshDatabase;

    public function test_cron_url_requires_valid_token(): void
    {
        config(['app.cron_token' => 'token-secreto-do-cron-123']);

        $this->get('/cron')->assertNotFound();
        $this->get('/cron', ['X-Cron-Auth' => 'errado'])->assertNotFound();
    }

    public function test_cron_url_is_disabled_without_configured_token(): void
    {
        config(['app.cron_token' => null]);

        $this->get('/cron', ['X-Cron-Auth' => ''])->assertNotFound();
    }

    public function test_cron_url_runs_due_tasks_with_valid_token(): void
    {
        config(['app.cron_token' => 'token-secreto-do-cron-123']);
        Http::fake();

        $this->travelTo(today()->setTime(10, 0));
        $this->post('/cron', [], ['X-Cron-Auth' => 'token-secreto-do-cron-123'])
            ->assertOk()
            ->assertJson(['ran' => ['insights-hora', 'insights-dia'], 'skipped' => false]);

        // Logo depois, nada está na hora de novo
        $this->travel(5)->minutes();
        $this->post('/cron', [], ['X-Cron-Auth' => 'token-secreto-do-cron-123'])
            ->assertJson(['ran' => []]);

        // Uma hora depois, só a tarefa de hora em hora
        $this->travel(56)->minutes();
        $this->post('/cron', [], ['X-Cron-Auth' => 'token-secreto-do-cron-123'])
            ->assertJson(['ran' => ['insights-hora']]);
    }

    public function test_cron_url_calls_sync_for_active_accounts(): void
    {
        config(['app.cron_token' => 'token-secreto-do-cron-123']);
        InstagramAccount::create(['ig_user_id' => 'ig1', 'username' => 'sg', 'page_id' => 'p', 'access_token' => 't']);
        Http::fake(['*' => Http::response(['data' => []])]);

        $this->get('/cron', ['X-Cron-Auth' => 'token-secreto-do-cron-123'])->assertOk();

        Http::assertSent(fn ($r) => str_contains($r->url(), '/ig1/insights'));
    }

    public function test_daily_task_waits_for_its_hour(): void
    {
        $runner = new CronRunner;
        $task = new CronTask('teste', 24 * 60, 'list', notBeforeHour: 4);

        $this->assertFalse($runner->isDue($task, today()->setTime(3, 59)));
        $this->assertTrue($runner->isDue($task, today()->setTime(4, 0)));
    }

    public function test_overlapping_run_is_skipped(): void
    {
        $lock = Cache::lock('cron:running', 60);
        $lock->get();

        $this->assertTrue(app(CronRunner::class)->runDue()['skipped']);

        $lock->release();
    }

    public function test_cron_command_and_status(): void
    {
        Http::fake();

        $this->artisan('app:cron')->expectsOutputToContain('Executadas: insights-hora, insights-dia')->assertSuccessful();
        $this->artisan('app:cron --status')->assertSuccessful();
    }

    public function test_cron_token_command_writes_env(): void
    {
        $file = sys_get_temp_dir().'/sg-cron-token.env';
        file_put_contents($file, "APP_NAME=SG\nCRON_TOKEN=\n");

        $this->artisan('app:cron-token', ['token' => 'abcdef0123456789abcd', '--env-file' => $file])->assertSuccessful();
        $this->assertStringContainsString("CRON_TOKEN=abcdef0123456789abcd\n", file_get_contents($file));

        $this->artisan('app:cron-token', ['token' => 'curto', '--env-file' => $file])->assertFailed();
        @unlink($file);
    }

    public function test_laravel_schedule_calls_cron_runner_every_minute(): void
    {
        $this->artisan('schedule:list')->expectsOutputToContain('app:cron')->assertSuccessful();
    }
}
