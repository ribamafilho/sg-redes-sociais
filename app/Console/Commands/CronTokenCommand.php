<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Str;

class CronTokenCommand extends Command
{
    protected $signature = 'app:cron-token {token? : Valor do cabeçalho X-Cron-Auth (vazio = gera um novo)}
        {--env-file= : Caminho do .env (padrão: .env do projeto)}';

    protected $description = 'Grava no .env a senha (X-Cron-Auth) usada pelo cron para chamar /cron';

    public function handle(): int
    {
        $envPath = $this->option('env-file') ?: base_path('.env');
        if (! file_exists($envPath)) {
            $this->error('Arquivo .env não encontrado. Rode primeiro: php artisan app:install');

            return self::FAILURE;
        }

        $token = trim((string) $this->argument('token')) ?: Str::random(40);
        if (! preg_match('/^[A-Za-z0-9_\-]{16,}$/', $token)) {
            $this->error('Use só letras, números, "-" ou "_", com pelo menos 16 caracteres.');

            return self::FAILURE;
        }

        $env = file_get_contents($envPath);
        $line = 'CRON_TOKEN='.$token;
        $env = preg_match('/^CRON_TOKEN=.*$/m', $env)
            ? preg_replace('/^CRON_TOKEN=.*$/m', $line, $env)
            : rtrim($env)."\n\n".$line."\n";
        file_put_contents($envPath, $env);

        $this->info('Senha do cron gravada.');
        $this->line('Endereço: '.rtrim((string) config('app.url'), '/').'/cron');
        $this->line('Cabeçalho: X-Cron-Auth: '.$token);
        $this->comment('Se usar config:cache, rode "php artisan config:cache" de novo.');

        return self::SUCCESS;
    }
}
