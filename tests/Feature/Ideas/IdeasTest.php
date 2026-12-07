<?php

namespace Tests\Feature\Ideas;

use App\Models\User;
use App\Modules\Competitors\Models\Competitor;
use App\Modules\Competitors\Models\CompetitorMedia;
use App\Modules\Ideas\Models\ContentProfile;
use App\Modules\Ideas\Models\Idea;
use App\Modules\Ideas\Models\IdeaBatch;
use App\Support\Ai\AiClient;
use App\Support\Ai\AiException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FakeAi implements AiClient
{
    public array $calls = [];

    public function __construct(public bool $configured = true, public ?string $fail = null) {}

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function json(string $system, string $prompt, array $schema, int $maxTokens = 16000): array
    {
        $this->calls[] = compact('system', 'prompt', 'schema');
        if ($this->fail) {
            throw new AiException($this->fail);
        }

        return ['model' => 'claude-opus-5-5', 'input_tokens' => 3000, 'output_tokens' => 2500, 'data' => ['ideas' => [[
            'title' => 'Batida no trânsito: o que fazer nos primeiros 5 minutos',
            'format' => 'reel',
            'hook' => 'Bateu o carro? Não saia discutindo. Faça isto primeiro.',
            'script' => [
                ['part' => 'Gancho', 'visual' => 'Carro parado com pisca alerta', 'speech' => 'Bateu o carro?', 'on_screen' => '5 minutos que mudam tudo'],
                ['part' => 'Passo 1', 'visual' => 'Triângulo na pista', 'speech' => 'Sinalize a via.', 'on_screen' => '1. Sinalize'],
            ],
            'caption' => 'Salve para não esquecer!',
            'hashtags' => '#protecaoveicular #transito',
            'cta' => 'Chame no WhatsApp',
            'why' => 'Reels de passo a passo estão com o maior engajamento entre os concorrentes.',
            'inspired_by' => ['C1', 'X9'],
        ]]]];
    }
}

class IdeasTest extends TestCase
{
    use RefreshDatabase;

    private FakeAi $ai;

    protected function setUp(): void
    {
        parent::setUp();
        $this->ai = new FakeAi;
        $this->app->instance(AiClient::class, $this->ai);
        $this->actingAs(User::factory()->create());
    }

    private function seedCompetitorPost(): void
    {
        $c = Competitor::create(['username' => 'rival', 'followers_count' => 1000, 'status' => 'active']);
        CompetitorMedia::create(['competitor_id' => $c->id, 'ig_media_id' => 'x1', 'media_type' => 'VIDEO', 'media_product_type' => 'REELS',
            'caption' => 'Passo a passo da batida', 'permalink' => 'https://instagram.com/p/x1', 'posted_at' => now()->subDays(3), 'like_count' => 120, 'comments_count' => 8]);
    }

    public function test_generate_flow_creates_ideas_with_inspirations(): void
    {
        $this->seedCompetitorPost();
        ContentProfile::current()->save();

        $this->post(route('ideas.generate'), ['focus' => 'acidentes', 'count' => 3])
            ->assertRedirect(route('ideas.index'));

        $batch = IdeaBatch::sole();
        // O lote roda depois da resposta; no teste, o app termina ao fim da requisição.
        $this->app->terminate();
        $batch->refresh();

        $this->assertSame(IdeaBatch::STATUS_DONE, $batch->status);
        $this->assertSame(3000, $batch->input_tokens);
        $idea = Idea::sole();
        $this->assertSame('reel', $idea->format);
        $this->assertCount(2, $idea->script);
        $this->assertSame([['label' => '@rival (reel)', 'url' => 'https://instagram.com/p/x1', 'ref' => 'C1']], $idea->inspirations);

        $prompt = $this->ai->calls[0]['prompt'];
        $this->assertStringContainsString('[C1] @rival', $prompt);
        $this->assertStringContainsString('Crie 3 ideias', $prompt);
        $this->assertStringContainsString('Foco pedido para estas ideias: acidentes', $prompt);
        $this->assertStringContainsString('proteção veicular', mb_strtolower($prompt));

        $this->get(route('ideas.index'))->assertOk()->assertSee('Batida no trânsito');
        $this->get(route('ideas.show', $idea))->assertOk()->assertSee('Sinalize a via.')->assertSee('Agendar com esta legenda');

        $this->post(route('ideas.status', $idea), ['status' => 'approved'])->assertSessionHas('status');
        $this->assertSame('approved', $idea->fresh()->status);
    }

    public function test_failure_is_recorded_and_shown(): void
    {
        $this->ai->fail = 'Limite de uso da IA atingido agora.';
        ContentProfile::current()->save();
        $batch = IdeaBatch::create(['count' => 2]);

        $this->artisan('ideas:generate')->assertSuccessful();

        $this->assertSame(IdeaBatch::STATUS_FAILED, $batch->fresh()->status);
        $this->get(route('ideas.index'))->assertSee('A última geração falhou');
    }

    public function test_requires_key_and_profile(): void
    {
        $this->ai->configured = false;
        $this->get(route('ideas.index'))->assertOk()->assertSee('Falta só ligar a IA');
        $this->post(route('ideas.generate'))->assertSessionHas('error');

        $this->ai->configured = true;
        $this->post(route('ideas.generate'))->assertRedirect(route('ideas.profile'));
        $this->assertSame(0, IdeaBatch::count());

        $this->put(route('ideas.profile.save'), ['business' => 'Proteção veicular em Sobral', 'ideas_per_batch' => 4, 'weekly_auto' => '1'])
            ->assertRedirect(route('ideas.index'));
        $this->assertSame(4, (int) ContentProfile::sole()->ideas_per_batch);
    }

    public function test_weekly_automatic_batch(): void
    {
        ContentProfile::current()->save();

        $this->artisan('ideas:generate', ['--auto' => true])->assertSuccessful();
        $this->assertTrue(IdeaBatch::sole()->automatic);
        $this->assertSame(1, Idea::count());

        // Na mesma semana, não cria outro
        $this->artisan('ideas:generate', ['--auto' => true])->assertSuccessful();
        $this->assertSame(1, IdeaBatch::count());
    }

    public function test_publication_form_prefilled_from_idea(): void
    {
        \App\Modules\Accounts\Models\InstagramAccount::create(['ig_user_id' => 'ig1', 'username' => 'sg', 'page_id' => 'p', 'access_token' => 't']);

        $this->get(route('publications.create', ['tipo' => 'reel', 'legenda' => 'Legenda da ideia #sg']))
            ->assertOk()->assertSee('Legenda da ideia #sg');
    }
}
