<?php

namespace Tests\Feature\System;

use App\Models\User;
use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Publishing\Models\Publication;
use App\Modules\System\Console\BackupCommand;
use App\Modules\System\Models\ActivityLog;
use App\Modules\System\Models\SystemAlert;
use App\Support\Meta\GraphClient;
use App\Support\Meta\MetaUsage;
use App\Support\System\Alerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SystemTest extends TestCase
{
    use RefreshDatabase;

    private InstagramAccount $account;

    protected function setUp(): void
    {
        parent::setUp();
        config(['meta.graph_version' => 'v26.0']);
        File::deleteDirectory(BackupCommand::dir());
        $this->account = InstagramAccount::create(['ig_user_id' => 'ig1', 'username' => 'sgprotecao', 'page_id' => 'p', 'access_token' => 'tok', 'status' => 'active']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(BackupCommand::dir());
        parent::tearDown();
    }

    public function test_alerts_are_deduplicated_and_reopened(): void
    {
        Alerts::raise('x', 'Título', 'Primeira');
        Alerts::raise('x', 'Título', 'Segunda');
        $alert = SystemAlert::sole();
        $this->assertSame(2, $alert->occurrences);
        $this->assertSame('Segunda', $alert->message);

        Alerts::resolve('x');
        $this->assertNotNull($alert->fresh()->resolved_at);

        Alerts::raise('x', 'Título', 'De novo');
        $this->assertNull($alert->fresh()->resolved_at);
        $this->assertSame(1, $alert->fresh()->occurrences);
    }

    public function test_backup_and_restore_round_trip(): void
    {
        $this->artisan('app:backup')->assertSuccessful();
        $files = glob(BackupCommand::dir().'/backup-*.json.gz');
        $this->assertCount(1, $files);
        $this->assertTrue(ActivityLog::where('action', 'backup')->exists());

        InstagramAccount::query()->delete();
        $this->artisan('app:backup', ['--restore' => basename($files[0]), '--force' => true])->assertSuccessful();

        $restored = InstagramAccount::sole();
        $this->assertSame('sgprotecao', $restored->username);
        $this->assertSame('tok', $restored->access_token);
    }

    public function test_health_check_flags_lost_connection_and_resolves_after_reconnect(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['error' => ['message' => 'Error validating access token', 'type' => 'OAuthException', 'code' => 190]], 400)
            ->push(['id' => 'ig1', 'username' => 'sgprotecao'])]);
        $this->artisan('app:health')->assertSuccessful();

        $this->assertSame(InstagramAccount::STATUS_NEEDS_RECONNECT, $this->account->fresh()->status);
        $alert = SystemAlert::firstWhere('key', 'conta:'.$this->account->id);
        $this->assertSame(Alerts::CRITICAL, $alert->level);
        $this->assertNull($alert->resolved_at);
        $this->assertTrue(SystemAlert::where('key', 'backup:atrasado')->exists());

        $this->account->fresh()->update(['status' => InstagramAccount::STATUS_ACTIVE]);
        $this->artisan('app:health')->assertSuccessful();
        $this->assertNotNull($alert->fresh()->resolved_at);
    }

    public function test_graph_usage_header_feeds_the_automation_brake(): void
    {
        Http::fake(['*' => Http::response(['id' => 'ig1'], 200, ['X-App-Usage' => json_encode(['call_count' => 82, 'total_time' => 10, 'total_cputime' => 5])])]);
        app(GraphClient::class)->get('ig1', ['fields' => 'id'], 'tok');

        $this->assertSame(82, MetaUsage::current());
        $this->assertFalse(MetaUsage::automationAllowed());
    }

    public function test_failed_publication_raises_alert_and_logs(): void
    {
        $publication = Publication::create([
            'instagram_account_id' => $this->account->id, 'type' => 'post', 'caption' => 'Oi',
            'scheduled_at' => now()->subMinute(), 'status' => Publication::STATUS_SCHEDULED,
        ]);
        $publication->items()->create(['position' => 0, 'path' => 'midia/x.jpg', 'kind' => 'image']);
        Http::fake(['*' => Http::response(['error' => ['message' => 'Media download failed', 'code' => -1]], 400)]);

        $this->artisan('instagram:publish-due');

        $this->assertSame(Publication::STATUS_FAILED, $publication->fresh()->status);
        $this->assertTrue(SystemAlert::where('key', 'publicacao:'.$publication->id)->whereNull('resolved_at')->exists());
        $this->assertTrue(ActivityLog::where('module', 'publicacoes')->where('action', 'falhou')->exists());
    }

    public function test_system_page_and_banner(): void
    {
        $this->actingAs(User::factory()->create());
        Alerts::raise('conta:1', 'Conta precisa ser reconectada', 'Reconecte', Alerts::CRITICAL);

        $this->get(route('system.index'))
            ->assertOk()
            ->assertSee('Conta precisa ser reconectada')
            ->assertSee('system-banner', false);

        $alert = SystemAlert::sole();
        $this->post(route('system.alerts.resolve', $alert))->assertRedirect();
        $this->assertNotNull($alert->fresh()->resolved_at);
    }

    public function test_backup_download_rejects_other_paths(): void
    {
        $this->actingAs(User::factory()->create());
        $this->get('/sistema/backup/..%2F.env')->assertNotFound();
    }

    public function test_health_endpoint_reports_cron(): void
    {
        $this->getJson('/saude')->assertStatus(503)->assertJson(['cron' => 'parado']);

        Cache::forever('cron:heartbeat', now()->getTimestamp());
        $this->getJson('/saude')->assertOk()->assertJson(['cron' => 'ok']);
    }

    public function test_disconnecting_keeps_schedules_and_history(): void
    {
        $this->actingAs(User::factory()->create());
        $publication = Publication::create(['instagram_account_id' => $this->account->id, 'type' => 'post', 'caption' => 'Oi',
            'scheduled_at' => now()->addHour(), 'status' => Publication::STATUS_SCHEDULED]);

        $this->delete(route('accounts.destroy', $this->account))->assertRedirect();

        $this->assertSame(InstagramAccount::STATUS_DISCONNECTED, $this->account->fresh()->status);
        $this->assertNotNull($publication->fresh());
        $this->artisan('app:health');
        $this->assertFalse(SystemAlert::where('key', 'conta:'.$this->account->id)->whereNull('resolved_at')->exists());
    }

    public function test_publication_waits_for_reconnection_then_gives_up(): void
    {
        $this->account->update(['status' => InstagramAccount::STATUS_DISCONNECTED]);
        $publication = Publication::create(['instagram_account_id' => $this->account->id, 'type' => 'post', 'caption' => 'Oi',
            'scheduled_at' => now()->subMinutes(5), 'status' => Publication::STATUS_SCHEDULED]);
        $publication->items()->create(['position' => 0, 'path' => 'x.jpg', 'kind' => 'image']);

        $this->artisan('instagram:publish-due');
        $this->assertSame(Publication::STATUS_SCHEDULED, $publication->fresh()->status);

        Publication::whereKey($publication->id)->update(['scheduled_at' => now()->subHours(25)]);
        $this->artisan('instagram:publish-due');
        $this->assertSame(Publication::STATUS_FAILED, $publication->fresh()->status);
    }

    public function test_recover_data_of_deleted_account_from_backup(): void
    {
        $this->actingAs(User::factory()->create());
        $publication = Publication::create(['instagram_account_id' => $this->account->id, 'type' => 'reel', 'caption' => 'Agendado',
            'scheduled_at' => now()->addDay(), 'status' => Publication::STATUS_SCHEDULED]);
        $publication->items()->create(['position' => 0, 'path' => '2026/12/video.mp4', 'kind' => 'video']);
        \Illuminate\Support\Facades\DB::table('ig_account_metrics')->insert(['instagram_account_id' => $this->account->id, 'date' => '2026-12-01', 'metric' => 'reach', 'value' => 10, 'created_at' => now(), 'updated_at' => now()]);
        $this->artisan('app:backup')->assertSuccessful();
        $file = basename(glob(BackupCommand::dir().'/backup-*.json.gz')[0]);

        // Como era antes: desconectar apagava a conta (e tudo dela) e conectar criava outra.
        $this->account->delete();
        $new = InstagramAccount::create(['ig_user_id' => 'ig1', 'username' => 'sgprotecao', 'page_id' => 'p', 'access_token' => 'novo', 'status' => 'active']);
        $this->assertSame(0, Publication::count());

        $this->post(route('system.backup.recover', $file))->assertSessionHas('status', fn ($s) => str_contains($s, '1 agendamentos'));

        $restored = Publication::sole();
        $this->assertSame($new->id, $restored->instagram_account_id);
        $this->assertSame('2026/12/video.mp4', $restored->items()->sole()->path);
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('ig_account_metrics')->where('instagram_account_id', $new->id)->count());
        $this->assertSame('novo', $new->fresh()->access_token, 'a conexão nova não é tocada');

        // Rodar de novo não duplica.
        $this->post(route('system.backup.recover', $file));
        $this->assertSame(1, Publication::count());
    }

    public function test_full_restore_from_page_saves_current_state_first(): void
    {
        $this->actingAs(User::factory()->create());
        $this->artisan('app:backup')->assertSuccessful();
        $file = basename(glob(BackupCommand::dir().'/backup-*.json.gz')[0]);
        $this->account->update(['username' => 'mudou']);

        $this->post(route('system.backup.restore', $file), ['confirmacao' => 'errado'])->assertSessionHasErrors('confirmacao');
        $this->assertSame('mudou', $this->account->fresh()->username);

        $this->post(route('system.backup.restore', $file), ['confirmacao' => 'RESTAURAR'])->assertSessionHas('status');
        $this->assertSame('sgprotecao', $this->account->fresh()->username);
        $this->assertCount(1, glob(BackupCommand::dir().'/*antes-de-restaurar*.json.gz'));
    }

    public function test_upload_accepts_only_backups(): void
    {
        $this->actingAs(User::factory()->create());
        $this->artisan('app:backup');
        $path = glob(BackupCommand::dir().'/backup-*.json.gz')[0];
        $copy = sys_get_temp_dir().'/meu-backup.json.gz';
        copy($path, $copy);

        $this->post(route('system.backup.upload'), ['arquivo' => new \Illuminate\Http\UploadedFile($copy, 'meu-backup.json.gz', null, null, true)])
            ->assertSessionHas('status');
        $this->assertCount(1, glob(BackupCommand::dir().'/backup-enviado-*.json.gz'));

        $bad = sys_get_temp_dir().'/x.json.gz';
        file_put_contents($bad, gzencode('oi'));
        $this->post(route('system.backup.upload'), ['arquivo' => new \Illuminate\Http\UploadedFile($bad, 'x.json.gz', null, null, true)])
            ->assertSessionHasErrors('arquivo');
    }
}
