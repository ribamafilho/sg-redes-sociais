<?php

namespace App\Modules\System\Console;

use App\Support\System\Activity;
use App\Support\System\Alerts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Backup do banco em JSON compactado (funciona na hospedagem compartilhada, sem mysqldump).
 * Os tokens da Meta já ficam criptografados no banco; para restaurar é preciso a mesma APP_KEY.
 */
class BackupCommand extends Command
{
    protected $signature = 'app:backup
        {--restore= : nome do arquivo de backup a restaurar (volta o banco inteiro)}
        {--recover= : nome do arquivo de backup de onde recuperar agendamentos e histórico de uma conta apagada}
        {--suffix= : complemento no nome do arquivo}
        {--force : confirma a restauração (apaga os dados atuais das tabelas do backup)}';

    protected $description = 'Faz (ou restaura) o backup diário do banco de dados';

    /** Tabelas temporárias que não precisam de backup. */
    private const SKIP = ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'failed_jobs', 'migrations', 'password_reset_tokens'];

    public static function dir(): string
    {
        return storage_path('app/backups');
    }

    public function handle(): int
    {
        if ($this->option('recover')) {
            try {
                $count = app(\App\Modules\System\Services\BackupRestorer::class)->recoverAccountData((string) $this->option('recover'));
            } catch (\RuntimeException $e) {
                $this->error($e->getMessage());

                return self::FAILURE;
            }
            foreach ($count as $what => $n) {
                $this->line("{$n} {$what}");
            }

            return self::SUCCESS;
        }

        return $this->option('restore') ? $this->restore((string) $this->option('restore')) : $this->backup((string) $this->option('suffix'));
    }

    private function backup(string $suffix = ''): int
    {
        @set_time_limit(300);
        if (! is_dir(self::dir())) {
            mkdir(self::dir(), 0750, true);
        }
        $base = self::dir().'/backup-'.now()->format('Y-m-d-His').$suffix;
        $file = $base.'.json.gz';
        for ($i = 2; is_file($file); $i++) {
            $file = "{$base}-{$i}.json.gz";
        }

        try {
            $gz = gzopen($file, 'wb6');
            $rows = 0;
            foreach (Schema::getTableListing(schemaQualified: false) as $table) {
                if (in_array($table, self::SKIP, true)) {
                    continue;
                }
                gzwrite($gz, json_encode(['table' => $table])."\n");
                foreach (DB::table($table)->orderBy(DB::raw('1'))->lazy(500) as $row) {
                    gzwrite($gz, json_encode(['row' => (array) $row], JSON_UNESCAPED_UNICODE)."\n");
                    $rows++;
                }
            }
            gzclose($gz);
        } catch (Throwable $e) {
            @unlink($file);
            Alerts::raise('backup', 'Backup falhou', 'O backup diário do banco falhou: '.$e->getMessage(), Alerts::CRITICAL);
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        // Mantém só os últimos N dias.
        $keep = max(1, (int) config('system.backup_days', 7));
        foreach (glob(self::dir().'/backup-*.json.gz') as $old) {
            if (filemtime($old) < now()->subDays($keep)->getTimestamp()) {
                @unlink($old);
            }
        }

        Alerts::resolve('backup');
        Activity::log('sistema', 'backup', sprintf('Backup do banco feito (%d registros, %s).', $rows, self::size(filesize($file))));
        $this->info('Backup salvo em '.$file);

        return self::SUCCESS;
    }

    private function restore(string $name): int
    {
        if (! $this->option('force')) {
            $this->warn('A restauração troca TODOS os dados atuais pelos do backup. Antes, uma cópia do estado atual é salva. Rode de novo com --force para confirmar.');

            return self::FAILURE;
        }
        try {
            \App\Modules\System\Services\BackupRestorer::path($name);
            if ($this->backup('-antes-de-restaurar') !== self::SUCCESS) {
                return self::FAILURE;
            }
            app(\App\Modules\System\Services\BackupRestorer::class)->restoreAll($name);
        } catch (\RuntimeException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Backup restaurado. O estado anterior foi salvo como um backup novo.');

        return self::SUCCESS;
    }

    public static function size(int $bytes): string
    {
        return $bytes > 1048576 ? round($bytes / 1048576, 1).' MB' : max(1, round($bytes / 1024)).' KB';
    }
}
