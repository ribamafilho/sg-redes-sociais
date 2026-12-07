<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Throwable;

/**
 * Instalação guiada: pergunta os dados, cria o .env, prepara o banco e cria o usuário do painel.
 * Pensado para ser rodado uma vez no SSH da hospedagem, sem editar arquivos à mão.
 */
class InstallCommand extends Command
{
    protected $signature = 'app:install
        {--env-file= : Caminho do .env a gerar (padrão: .env do projeto)}
        {--skip-database : Só gera o .env, sem migrar o banco nem criar usuário}';

    protected $description = 'Instalação guiada do sistema (gera o .env, cria as tabelas e o usuário do painel)';

    public function handle(): int
    {
        $envPath = $this->option('env-file') ?: base_path('.env');

        if (file_exists($envPath) && ! $this->confirm('Já existe um arquivo .env. Deseja substituir?', false)) {
            $this->info('Nada foi alterado.');

            return self::SUCCESS;
        }

        $this->info('Responda as perguntas abaixo. Para manter o valor sugerido, só aperte Enter.');

        $url = rtrim($this->ask('Endereço do sistema', 'https://app.sgprotecaoveicular.com.br'), '/');
        $db = [
            'DB_HOST' => $this->ask('MySQL: servidor (host)'),
            'DB_DATABASE' => $this->ask('MySQL: nome do banco'),
            'DB_USERNAME' => $this->ask('MySQL: usuário'),
            'DB_PASSWORD' => (string) $this->secret('MySQL: senha (não aparece enquanto digita)'),
        ];
        $meta = [
            'META_APP_ID' => $this->ask('Meta: ID da app'),
            'META_APP_SECRET' => (string) $this->secret('Meta: chave secreta da app (não aparece enquanto digita)'),
        ];

        $values = ['APP_URL' => $url, 'APP_KEY' => $this->generateKey()] + $db + $meta;
        file_put_contents($envPath, $this->renderEnv(file_get_contents(base_path('.env.example')), $values));
        @chmod($envPath, 0600);
        $this->info('Arquivo .env criado.');

        if ($this->option('skip-database')) {
            return self::SUCCESS;
        }

        // Aplica os novos dados de conexão neste mesmo processo.
        config([
            'database.default' => 'mysql',
            'database.connections.mysql.host' => $db['DB_HOST'],
            'database.connections.mysql.database' => $db['DB_DATABASE'],
            'database.connections.mysql.username' => $db['DB_USERNAME'],
            'database.connections.mysql.password' => $db['DB_PASSWORD'],
        ]);
        DB::purge('mysql');

        try {
            DB::connection('mysql')->getPdo();
        } catch (Throwable $e) {
            $this->error('Não consegui conectar no MySQL: '.$e->getMessage());
            $this->line('Confira os dados no painel da KingHost e rode "php artisan app:install" de novo.');

            return self::FAILURE;
        }

        $this->info('Criando as tabelas...');
        Artisan::call('migrate', ['--force' => true], $this->output);

        $this->createAdmin();

        $this->newLine();
        $this->info("Instalação concluída. Acesse {$url} e entre com o e-mail e a senha que você acabou de criar.");

        return self::SUCCESS;
    }

    private function createAdmin(): void
    {
        $email = $this->ask('E-mail para entrar no painel');
        while (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $email = $this->ask('E-mail inválido. Digite de novo');
        }

        do {
            $password = (string) $this->secret('Senha do painel (mínimo 10 caracteres)');
            $confirm = (string) $this->secret('Repita a senha');
            $ok = strlen($password) >= 10 && $password === $confirm;
            if (! $ok) {
                $this->warn('As senhas não conferem ou têm menos de 10 caracteres.');
            }
        } while (! $ok);

        User::updateOrCreate(['email' => $email], ['name' => 'Administrador', 'password' => Hash::make($password)]);
        $this->info("Usuário {$email} criado.");
    }

    private function generateKey(): string
    {
        return 'base64:'.base64_encode(Encrypter::generateKey(config('app.cipher', 'AES-256-CBC')));
    }

    /** Troca os valores no modelo do .env, colocando aspas para aceitar qualquer caractere. */
    public function renderEnv(string $template, array $values): string
    {
        foreach ($values as $key => $value) {
            $line = $key.'='.$this->quote((string) $value);
            $pattern = '/^'.preg_quote($key, '/').'=.*$/m';
            $template = preg_match($pattern, $template)
                ? preg_replace_callback($pattern, fn () => $line, $template)
                : rtrim($template)."\n".$line."\n";
        }

        return $template;
    }

    private function quote(string $value): string
    {
        if ($value === '' || preg_match('/^[A-Za-z0-9_.:\/\-+=]+$/', $value)) {
            return $value;
        }

        return '"'.str_replace(['\\', '"', '$'], ['\\\\', '\\"', '\\$'], $value).'"';
    }
}
