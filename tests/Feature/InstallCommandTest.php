<?php

namespace Tests\Feature;

use Dotenv\Dotenv;
use Tests\TestCase;

class InstallCommandTest extends TestCase
{
    private string $envFile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->envFile = sys_get_temp_dir().'/sg-install-test.env';
        @unlink($this->envFile);
    }

    protected function tearDown(): void
    {
        @unlink($this->envFile);
        parent::tearDown();
    }

    public function test_generates_env_file_with_answers(): void
    {
        $this->artisan('app:install', ['--env-file' => $this->envFile, '--skip-database' => true])
            ->expectsQuestion('Endereço do sistema', 'https://app.exemplo.com.br/')
            ->expectsQuestion('MySQL: servidor (host)', 'mysql.exemplo.com.br')
            ->expectsQuestion('MySQL: nome do banco', 'sgbanco')
            ->expectsQuestion('MySQL: usuário', 'sguser')
            ->expectsQuestion('MySQL: senha (não aparece enquanto digita)', 'p@ss "com" $aspas#')
            ->expectsQuestion('Meta: ID da app', '123456')
            ->expectsQuestion('Meta: chave secreta da app (não aparece enquanto digita)', 'abc123secret')
            ->assertSuccessful();

        $env = Dotenv::parse(file_get_contents($this->envFile));

        $this->assertSame('https://app.exemplo.com.br', $env['APP_URL']);
        $this->assertStringStartsWith('base64:', $env['APP_KEY']);
        $this->assertSame('mysql', $env['DB_CONNECTION']);
        $this->assertSame('mysql.exemplo.com.br', $env['DB_HOST']);
        $this->assertSame('p@ss "com" $aspas#', $env['DB_PASSWORD']);
        $this->assertSame('123456', $env['META_APP_ID']);
        $this->assertSame('abc123secret', $env['META_APP_SECRET']);
        $this->assertSame('America/Sao_Paulo', $env['APP_TIMEZONE']);
    }

    public function test_does_not_overwrite_existing_env_without_confirmation(): void
    {
        file_put_contents($this->envFile, 'APP_NAME=Antigo');

        $this->artisan('app:install', ['--env-file' => $this->envFile])
            ->expectsConfirmation('Já existe um arquivo .env. Deseja substituir?', 'no')
            ->assertSuccessful();

        $this->assertSame('APP_NAME=Antigo', file_get_contents($this->envFile));
    }
}
