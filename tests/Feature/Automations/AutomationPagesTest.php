<?php

namespace Tests\Feature\Automations;

use App\Models\User;
use App\Modules\Automations\Models\AutomationSetting;
use App\Modules\Automations\Models\CommentRule;
use App\Modules\Automations\Models\DmFlow;
use App\Support\Cron\CronRunner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AutomationPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->create());
    }

    public function test_tabs_render(): void
    {
        CommentRule::create(['name' => 'Cotação', 'keywords' => ['preço'], 'replies' => ['Oi!'], 'active' => true]);
        DmFlow::create(['name' => 'Fluxo X', 'keywords' => ['oi'], 'steps' => [['text' => 'Olá', 'options' => []]], 'active' => true]);

        $this->get(route('automations.index'))->assertOk()->assertSee('Cotação')->assertSee('Respostas em comentários');
        $this->get(route('automations.index', ['aba' => 'direct']))->assertOk()->assertSee('Fluxo X')->assertSee('testadoras');
        $this->get(route('automations.index', ['aba' => 'ajustes']))->assertOk()->assertSee('Horário de silêncio');
        $this->get(route('automations.rules.create'))->assertOk();
        $this->get(route('automations.flows.create'))->assertOk();
    }

    public function test_turning_on_only_counts_from_now(): void
    {
        $this->post(route('automations.toggle', 'comentarios'))->assertRedirect();
        $settings = AutomationSetting::current();
        $this->assertTrue($settings->comments_enabled);
        $this->assertTrue($settings->comments_enabled_at->gt(now()->subMinute()));

        $this->post(route('automations.toggle', 'comentarios'));
        $this->assertFalse($settings->fresh()->comments_enabled);
    }

    public function test_rule_is_saved_with_clean_keywords_and_variations(): void
    {
        $this->post(route('automations.rules.store'), [
            'name' => 'Cotação', 'keywords' => 'preço, Cotação,, preco', 'replies' => "Oi {nome}!\n\n  Te chamei no Direct  ", 'active' => '1',
        ])->assertRedirect(route('automations.index'));

        $rule = CommentRule::sole();
        $this->assertSame(['preço', 'Cotação'], $rule->keywords);
        $this->assertSame(['Oi {nome}!', 'Te chamei no Direct'], $rule->replies);
        $this->assertTrue($rule->matches('qual o preco?'));
        $this->assertFalse($rule->matches('precisa de algo'));
    }

    public function test_rule_needs_an_action(): void
    {
        $this->post(route('automations.rules.store'), ['name' => 'Vazia', 'keywords' => 'x'])->assertSessionHasErrors('replies');
    }

    public function test_flow_validation_and_trailing_empty_steps(): void
    {
        $this->post(route('automations.flows.store'), [
            'name' => 'Cotação', 'keywords' => 'cotação', 'active' => '1',
            'steps' => [
                ['text' => 'Oi!', 'options' => [['label' => 'Carro', 'next' => 2], ['label' => '', 'next' => 0]]],
                ['text' => 'Modelo e ano?', 'options' => []],
                ['text' => '', 'options' => [['label' => '', 'next' => 0]]],
            ],
        ])->assertRedirect();
        $flow = DmFlow::sole();
        $this->assertCount(2, $flow->steps);
        $this->assertSame([['label' => 'Carro', 'next' => 2]], $flow->steps[0]['options']);
        $this->assertSame(2, $flow->nextFor(1, ' CARRO '));
        $this->assertNull($flow->nextFor(1, 'caminhão'));

        $this->post(route('automations.flows.store'), [
            'name' => 'Quebrado', 'keywords' => 'x',
            'steps' => [['text' => 'Oi', 'options' => [['label' => 'Ir', 'next' => 5]]]],
        ])->assertSessionHasErrors('steps.0.options');
    }

    public function test_cron_task_is_registered(): void
    {
        $this->assertContains('automacoes', collect(app(CronRunner::class)->tasks())->pluck('name')->all());
    }
}
