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
        {--restore= : nome do arquivo de backup a restaurar}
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
        return $this->option('restore') ? $this->restore((string) $this->option('restore')) : $this->backup();
    }

    private function backup(): int
    {
        @set_time_limit(300);
        if (! is_dir(self::dir())) {
            mkdir(self::dir(), 0750, true);
        }
        $file = self::dir().'/backup-'.now()->format('Y-m-d-His').'.json.gz';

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
        $file = self::dir().'/'.basename($name);
        if (! is_file($file)) {
            $this->error('Arquivo não encontrado: '.$file);

            return self::FAILURE;
        }
        if (! $this->option('force')) {
            $this->warn('A restauração apaga os dados atuais das tabelas do backup. Rode de novo com --force para confirmar.');

            return self::FAILURE;
        }

        @set_time_limit(600);
        $gz = gzopen($file, 'rb');
        $table = null;
        $batch = [];
        $flush = function () use (&$batch, &$table) {
            if ($batch && $table) {
                DB::table($table)->insert($batch);
            }
            $batch = [];
        };

        Schema::disableForeignKeyConstraints();
        try {
            while (($line = gzgets($gz)) !== false) {
                $data = json_decode($line, true);
                if (isset($data['table'])) {
                    $flush();
                    $table = $data['table'];
                    DB::table($table)->delete();
                } elseif (isset($data['row']) && $table) {
                    $batch[] = $data['row'];
                    if (count($batch) >= 200) {
                        $flush();
                    }
                }
            }
            $flush();
        } finally {
            gzclose($gz);
            Schema::enableForeignKeyConstraints();
        }

        $this->info('Backup restaurado.');

        return self::SUCCESS;
    }

    public static function size(int $bytes): string
    {
        return $bytes > 1048576 ? round($bytes / 1048576, 1).' MB' : max(1, round($bytes / 1024)).' KB';
    }
}
