<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/painel')->assertRedirect('/login');
        $this->get('/contas')->assertRedirect('/login');
    }

    public function test_user_can_log_in_and_out(): void
    {
        $user = User::factory()->create(['password' => 'senha-segura-123']);

        $this->post('/login', ['email' => $user->email, 'password' => 'senha-segura-123'])
            ->assertRedirect(route('dashboard'));
        $this->assertAuthenticatedAs($user);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_wrong_password_is_rejected_and_throttled(): void
    {
        $user = User::factory()->create(['password' => 'senha-segura-123']);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'errada'])->assertSessionHasErrors('email');
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'senha-segura-123'])
            ->assertSessionHasErrors('email');
        $this->assertStringStartsWith('Muitas tentativas.', session('errors')->first('email'));
        $this->assertGuest();
    }

    public function test_create_admin_command(): void
    {
        $this->artisan('app:create-admin', ['email' => 'admin@example.com'])
            ->expectsQuestion('Senha (mínimo 10 caracteres)', 'uma-senha-longa')
            ->assertSuccessful();

        $this->assertDatabaseHas('users', ['email' => 'admin@example.com']);
    }
}
