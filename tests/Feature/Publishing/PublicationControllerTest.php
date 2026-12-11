<?php

namespace Tests\Feature\Publishing;

use App\Models\User;
use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Publishing\Models\MentionList;
use App\Modules\Publishing\Models\Publication;
use App\Modules\Publishing\Services\MediaStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PublicationControllerTest extends TestCase
{
    use RefreshDatabase;

    private InstagramAccount $account;

    private string $mediaDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mediaDir = sys_get_temp_dir().'/sg-midia-test';
        File::deleteDirectory($this->mediaDir);
        config(['publishing.media_path' => $this->mediaDir, 'app.url' => 'https://app.exemplo.com.br']);
        $this->app->forgetInstance(MediaStorage::class);

        $this->account = InstagramAccount::create(['ig_user_id' => 'ig1', 'username' => 'sg', 'page_id' => 'p', 'access_token' => 't']);
        $this->actingAs(User::factory()->create());
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->mediaDir);
        parent::tearDown();
    }

    private function payload(array $overrides = []): array
    {
        return $overrides + [
            'instagram_account_id' => $this->account->id,
            'type' => 'post',
            'files' => [UploadedFile::fake()->image('foto.jpg', 1080, 1350)],
            'caption' => 'Olá #sg',
            'when' => 'schedule',
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ];
    }

    public function test_pages_render(): void
    {
        $this->get(route('publications.index'))->assertOk()->assertSee('Nova publicação');
        $this->get(route('publications.create'))->assertOk()->assertSee('Marcar perfis');
        $this->get(route('publications.lists.index'))->assertOk();
    }

    public function test_schedules_post_with_mentions_from_list_and_text(): void
    {
        $list = MentionList::create(['name' => 'Parceiros', 'usernames' => ['parceiro1', 'parceiro2']]);

        $this->post(route('publications.store'), $this->payload([
            'type' => 'story',
            'files' => [UploadedFile::fake()->image('story.jpg', 1080, 1920)],
            'mention_lists' => [$list->id],
            'mentions_text' => '@Outro, parceiro1',
        ]))->assertRedirect(route('publications.index'))->assertSessionHas('status');

        $p = Publication::with('items')->sole();
        $this->assertSame('story', $p->type);
        $this->assertNull($p->caption); // story não tem legenda
        $this->assertEqualsCanonicalizing(['outro', 'parceiro1', 'parceiro2'], $p->mentions);
        $this->assertSame(Publication::STATUS_SCHEDULED, $p->status);
        $this->assertFileExists($this->mediaDir.'/'.$p->items[0]->path);
    }

    public function test_reel_with_cover_collaborators_and_location(): void
    {
        $this->post(route('publications.store'), $this->payload([
            'type' => 'reel',
            'files' => [UploadedFile::fake()->create('video.mp4', 500, 'video/mp4')],
            'cover' => UploadedFile::fake()->image('capa.jpg', 1080, 1920),
            'collaborators_text' => '@parceiro1, parceiro2',
            'location_id' => '1234567',
            'location_name' => 'SG Proteção Veicular',
            'trial' => '1',
            'trial_graduation' => 'MANUAL',
        ]))->assertRedirect(route('publications.index'));
        $this->assertSame('MANUAL', Publication::sole()->trial_graduation);

        $p = Publication::sole();
        $this->assertSame(['parceiro1', 'parceiro2'], $p->collaborators);
        $this->assertSame('1234567', $p->location_id);
        $this->assertSame('SG Proteção Veicular', $p->location_name);
        $this->assertNotNull($p->cover_path);
        $this->assertFileExists($this->mediaDir.'/'.$p->cover_path);

        // Trocar a capa na edição apaga a anterior
        $old = $p->cover_path;
        $this->put(route('publications.update', $p), [
            'cover' => UploadedFile::fake()->image('nova.jpg', 1080, 1920),
            'when' => 'schedule',
            'scheduled_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertRedirect();
        $this->assertNotSame($old, $p->fresh()->cover_path);
        $this->assertFileDoesNotExist($this->mediaDir.'/'.$old);
        $this->assertNull($p->fresh()->location_id);
    }

    public function test_collaborator_limit(): void
    {
        $this->post(route('publications.store'), $this->payload(['collaborators_text' => '@a1 @a2 @a3 @a4']))
            ->assertSessionHasErrors('collaborators_text');
        $this->assertSame(0, Publication::count());
    }

    public function test_location_search(): void
    {
        Http::fake([
            '*/pages/search*' => Http::response(['data' => [
                ['id' => '111', 'name' => 'Loja Centro', 'location' => ['street' => 'Rua A, 10', 'city' => 'Teresina', 'state' => 'PI']],
                ['id' => '222', 'name' => 'Página sem endereço'],
            ]]),
            '*/sgprotecao*' => Http::response(['id' => '333', 'name' => 'SG', 'location' => ['city' => 'Teresina']]),
        ]);

        $this->getJson(route('publications.locations', ['q' => 'loja']))
            ->assertOk()
            ->assertJsonPath('results.0', ['id' => '111', 'name' => 'Loja Centro', 'address' => 'Rua A, 10, Teresina, PI'])
            ->assertJsonCount(1, 'results');

        $this->getJson(route('publications.locations', ['q' => 'https://www.facebook.com/sgprotecao']))
            ->assertJsonPath('results.0.id', '333');
    }

    public function test_location_search_explains_when_meta_refuses(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'Requires Page Public Metadata Access', 'code' => 10]], 400)]);

        $this->getJson(route('publications.locations', ['q' => 'loja']))
            ->assertOk()
            ->assertJsonCount(0, 'results')
            ->assertJsonPath('error', fn ($e) => str_contains($e, 'link da página'));
    }

    public function test_png_is_converted_to_jpeg(): void
    {
        $this->post(route('publications.store'), $this->payload([
            'files' => [UploadedFile::fake()->image('arte.png', 1080, 1080)],
        ]))->assertSessionHasNoErrors();

        $path = Publication::sole()->items[0]->path;
        $this->assertStringEndsWith('.jpg', $path);
        $this->assertSame('image/jpeg', mime_content_type($this->mediaDir.'/'.$path));
    }

    public function test_rejects_wrong_aspect_ratio_for_feed(): void
    {
        $this->post(route('publications.store'), $this->payload([
            'files' => [UploadedFile::fake()->image('alta.jpg', 1080, 1920)],
        ]))->assertSessionHasErrors('files');

        $this->assertSame(0, Publication::count());
    }

    public function test_type_rules(): void
    {
        $this->post(route('publications.store'), $this->payload(['type' => 'reel']))->assertSessionHasErrors('files');
        $this->post(route('publications.store'), $this->payload(['type' => 'carousel']))->assertSessionHasErrors('files');
        $this->post(route('publications.store'), $this->payload([
            'files' => [UploadedFile::fake()->image('a.jpg', 1080, 1080), UploadedFile::fake()->image('b.jpg', 1080, 1080)],
        ]))->assertSessionHasErrors('files');

        $this->post(route('publications.store'), $this->payload([
            'type' => 'carousel',
            'files' => [UploadedFile::fake()->image('a.jpg', 1080, 1080), UploadedFile::fake()->image('b.jpg', 1080, 1350)],
        ]))->assertSessionHasNoErrors();
        $this->assertSame(2, Publication::sole()->items()->count());
    }

    public function test_mention_limits(): void
    {
        $many = implode(' ', array_map(fn ($i) => "perfil{$i}", range(1, 21)));
        $this->post(route('publications.store'), $this->payload(['mentions_text' => $many]))->assertSessionHasErrors('mentions_text');
        $this->post(route('publications.store'), $this->payload(['mentions_text' => 'nome inválido!']))->assertSessionHasErrors('mentions_text');
        $this->assertSame(0, Publication::count());
    }

    public function test_rejects_past_schedule_and_too_many_hashtags(): void
    {
        $this->post(route('publications.store'), $this->payload(['scheduled_at' => now()->subHour()->format('Y-m-d\TH:i')]))
            ->assertSessionHasErrors('scheduled_at');
        $this->post(route('publications.store'), $this->payload(['caption' => implode(' ', array_map(fn ($i) => "#t{$i}", range(1, 31)))]))
            ->assertSessionHasErrors('caption');
    }

    public function test_publish_now_publishes_image_immediately(): void
    {
        Http::fake([
            '*/ig1/media_publish' => Http::response(['id' => 'm1']),
            '*/ig1/media' => Http::response(['id' => 'c1']),
            '*' => Http::response(['status_code' => 'FINISHED', 'permalink' => 'https://instagram.com/p/1']),
        ]);

        $this->post(route('publications.store'), $this->payload(['when' => 'now', 'scheduled_at' => null]))
            ->assertSessionHas('status', 'Publicado no Instagram.');

        $this->assertSame(Publication::STATUS_PUBLISHED, Publication::sole()->status);
    }

    public function test_edit_cancel_retry_and_delete(): void
    {
        $this->post(route('publications.store'), $this->payload());
        $p = Publication::sole();

        $this->get(route('publications.edit', $p))->assertOk();
        $newTime = now()->addDays(2)->setTime(10, 30);
        $this->put(route('publications.update', $p), [
            'caption' => 'Nova legenda', 'when' => 'schedule', 'scheduled_at' => $newTime->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();
        $p->refresh();
        $this->assertSame('Nova legenda', $p->caption);
        $this->assertSame($newTime->format('Y-m-d H:i'), $p->scheduled_at->format('Y-m-d H:i'));

        $this->post(route('publications.cancel', $p))->assertRedirect(route('publications.index'));
        $this->assertSame(Publication::STATUS_CANCELLED, $p->fresh()->status);

        $file = $this->mediaDir.'/'.$p->items()->first()->path;
        $this->delete(route('publications.destroy', $p))->assertRedirect(route('publications.index'));
        $this->assertSame(0, Publication::count());
        $this->assertFileDoesNotExist($file);
    }

    public function test_retry_failed_publication(): void
    {
        Http::fake(['*' => Http::response(['error' => ['message' => 'falhou', 'code' => 2]], 500)]);
        $this->post(route('publications.store'), $this->payload());
        $p = Publication::sole();
        $p->update(['status' => Publication::STATUS_FAILED, 'error' => 'falhou']);

        $this->post(route('publications.retry', $p))->assertRedirect(route('publications.index'));
        $this->assertSame(1, $p->fresh()->attempts); // tentou de novo na hora
    }

    public function test_mention_lists_crud(): void
    {
        $this->post(route('publications.lists.store'), ['name' => 'Equipe', 'usernames' => "@Ana\njoao.silva, @ana"])
            ->assertRedirect(route('publications.lists.index'));
        $list = MentionList::sole();
        $this->assertSame(['ana', 'joao.silva'], $list->usernames);

        $this->put(route('publications.lists.update', $list), ['name' => 'Equipe SG', 'usernames' => '@maria'])->assertSessionHasNoErrors();
        $this->assertSame(['maria'], $list->fresh()->usernames);

        $this->post(route('publications.lists.store'), ['name' => 'X', 'usernames' => 'inválido!'])->assertSessionHasErrors('usernames');

        $this->delete(route('publications.lists.destroy', $list));
        $this->assertSame(0, MentionList::count());
    }

    public function test_media_cleanup_removes_old_files(): void
    {
        $this->post(route('publications.store'), $this->payload());
        $p = Publication::sole();
        $file = $this->mediaDir.'/'.$p->items()->first()->path;
        $p->update(['status' => Publication::STATUS_PUBLISHED]);
        Publication::whereKey($p->id)->update(['updated_at' => now()->subDays(30)]);
        $this->artisan('instagram:publish-due --cleanup')->assertSuccessful();
        $this->assertFileExists($file, 'fica 60 dias no servidor');

        Publication::whereKey($p->id)->update(['updated_at' => now()->subDays(61)]);
        $orphan = $this->mediaDir.'/2026/01/sobra.jpg';
        @mkdir(dirname($orphan), 0755, true);
        file_put_contents($orphan, 'x');
        touch($orphan, now()->subDays(70)->getTimestamp());
        $recent = $this->mediaDir.'/2026/01/nova.jpg';
        file_put_contents($recent, 'x');

        $this->artisan('instagram:publish-due --cleanup')->assertSuccessful();
        $this->assertFileDoesNotExist($file);
        $this->assertFileDoesNotExist($orphan);
        $this->assertFileExists($recent);
        $this->assertNotNull($p->fresh()->media_removed_at);
    }

    public function test_large_file_arrives_in_chunks_and_is_scheduled(): void
    {
        $image = UploadedFile::fake()->image('grande.jpg', 1080, 1350);
        $bytes = file_get_contents($image->getRealPath());
        $half = intdiv(strlen($bytes), 2);
        $id = (string) \Illuminate\Support\Str::uuid();

        foreach ([substr($bytes, 0, $half), substr($bytes, $half)] as $i => $part) {
            $chunk = UploadedFile::fake()->createWithContent('parte', $part);
            $response = $this->postJson(route('publications.upload'), ['upload_id' => $id, 'index' => $i, 'total' => 2, 'name' => 'grande.jpg', 'chunk' => $chunk])->assertOk();
        }
        $response->assertJson(['upload' => $id, 'complete' => true]);

        $payload = $this->payload(['uploads' => [$id]]);
        unset($payload['files']);
        $this->post(route('publications.store'), $payload)->assertSessionHasNoErrors();

        $item = Publication::sole()->items()->sole();
        $this->assertSame($bytes, file_get_contents($this->mediaDir.'/'.$item->path));
        $this->assertFileDoesNotExist(storage_path("app/uploads/{$id}.bin"));
    }

    public function test_chunk_upload_rejects_bad_ids_and_missing_uploads(): void
    {
        $this->postJson(route('publications.upload'), ['upload_id' => '../x', 'index' => 0, 'total' => 1, 'name' => 'a.jpg',
            'chunk' => UploadedFile::fake()->create('parte', 10)])->assertStatus(422);

        $payload = $this->payload(['uploads' => [(string) \Illuminate\Support\Str::uuid()]]);
        unset($payload['files']);
        $this->post(route('publications.store'), $payload)->assertSessionHasErrors('files');
    }
}
