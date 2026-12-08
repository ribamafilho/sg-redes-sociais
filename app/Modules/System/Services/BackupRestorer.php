<?php

namespace App\Modules\System\Services;

use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\System\Console\BackupCommand;
use App\Support\System\Activity;
use Generator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Restauração dos backups do banco.
 *  - restoreAll: volta o banco inteiro para o momento do backup (antes, guarda uma cópia do estado atual).
 *  - recoverAccountData: só traz de volta agendamentos, publicações e histórico de insights de uma conta
 *    que foi apagada e conectada de novo, sem mexer no resto.
 */
class BackupRestorer
{
    public static function path(string $name): string
    {
        $name = basename($name);
        if (! preg_match('/^backup-[\w-]+\.json\.gz$/', $name) || ! is_file(BackupCommand::dir().'/'.$name)) {
            throw new RuntimeException('Arquivo de backup não encontrado: '.$name);
        }

        return BackupCommand::dir().'/'.$name;
    }

    /** @return Generator<array{0: string, 1: array}> */
    private function rows(string $file, ?array $only = null): Generator
    {
        $gz = gzopen($file, 'rb');
        if (! $gz) {
            throw new RuntimeException('Não foi possível abrir o backup.');
        }
        $table = null;
        try {
            while (($line = gzgets($gz)) !== false) {
                $data = json_decode($line, true);
                if (isset($data['table'])) {
                    $table = $data['table'];
                    yield [$table, null];
                } elseif (isset($data['row']) && $table && ($only === null || in_array($table, $only, true))) {
                    yield [$table, $data['row']];
                }
            }
        } finally {
            gzclose($gz);
        }
    }

    public function restoreAll(string $name): void
    {
        $file = self::path($name);
        $existing = Schema::getTableListing(schemaQualified: false);
        @set_time_limit(600);

        Schema::disableForeignKeyConstraints();
        try {
            DB::transaction(function () use ($file, $existing) {
                $batch = [];
                $table = null;
                $flush = function () use (&$batch, &$table) {
                    if ($batch && $table) {
                        DB::table($table)->insert($batch);
                    }
                    $batch = [];
                };
                foreach ($this->rows($file) as [$t, $row]) {
                    if ($row === null) {
                        $flush();
                        $table = in_array($t, $existing, true) ? $t : null;
                        if ($table) {
                            DB::table($table)->delete();
                        }

                        continue;
                    }
                    if ($table) {
                        $batch[] = $row;
                        if (count($batch) >= 200) {
                            $flush();
                        }
                    }
                }
                $flush();
            });
        } finally {
            Schema::enableForeignKeyConstraints();
        }
        Activity::log('sistema', 'restaurado', 'Banco restaurado a partir do backup '.basename($file));
    }

    /** @return array<string, int> quantos registros voltaram, por tipo */
    public function recoverAccountData(string $name): array
    {
        $file = self::path($name);
        $tables = ['instagram_accounts', 'publications', 'publication_items', 'ig_account_metrics', 'ig_media', 'ig_media_metrics'];
        $data = array_fill_keys($tables, []);
        foreach ($this->rows($file, $tables) as [$t, $row]) {
            if ($row !== null) {
                $data[$t][] = $row;
            }
        }

        // Conta do backup que não existe mais com o mesmo id, mas foi conectada de novo (mesmo ig_user_id).
        $accounts = [];
        foreach ($data['instagram_accounts'] as $old) {
            $current = InstagramAccount::where('ig_user_id', $old['ig_user_id'])->first();
            if ($current && $current->id !== (int) $old['id']) {
                $accounts[(int) $old['id']] = $current->id;
            }
        }
        $count = ['agendamentos e publicações' => 0, 'posts com métricas' => 0, 'dias de métricas da conta' => 0];
        if (! $accounts) {
            return $count;
        }

        DB::transaction(function () use ($data, $accounts, &$count) {
            $publications = [];
            foreach ($data['publications'] as $row) {
                $account = $accounts[(int) $row['instagram_account_id']] ?? null;
                if (! $account) {
                    continue;
                }
                $oldId = (int) $row['id'];
                $already = DB::table('publications')->where('instagram_account_id', $account)
                    ->where('created_at', $row['created_at'])->where('type', $row['type'])->value('id');
                if ($already) {
                    continue;
                }
                unset($row['id']);
                $row['instagram_account_id'] = $account;
                $publications[$oldId] = DB::table('publications')->insertGetId($row);
                $count['agendamentos e publicações']++;
            }
            foreach ($data['publication_items'] as $row) {
                if (isset($publications[(int) $row['publication_id']])) {
                    unset($row['id']);
                    $row['publication_id'] = $publications[(int) $row['publication_id']];
                    DB::table('publication_items')->insert($row);
                }
            }

            $media = [];
            foreach ($data['ig_media'] as $row) {
                $account = $accounts[(int) $row['instagram_account_id']] ?? null;
                if (! $account) {
                    continue;
                }
                $oldId = (int) $row['id'];
                $existing = DB::table('ig_media')->where('ig_media_id', $row['ig_media_id'])->value('id');
                if ($existing) {
                    $media[$oldId] = $existing;

                    continue;
                }
                unset($row['id']);
                $row['instagram_account_id'] = $account;
                $media[$oldId] = DB::table('ig_media')->insertGetId($row);
                $count['posts com métricas']++;
            }
            foreach ($data['ig_media_metrics'] as $row) {
                if (isset($media[(int) $row['ig_media_id']])) {
                    unset($row['id']);
                    $row['ig_media_id'] = $media[(int) $row['ig_media_id']];
                    DB::table('ig_media_metrics')->insertOrIgnore($row);
                }
            }
            $days = [];
            foreach ($data['ig_account_metrics'] as $row) {
                $account = $accounts[(int) $row['instagram_account_id']] ?? null;
                if ($account) {
                    unset($row['id']);
                    $row['instagram_account_id'] = $account;
                    if (DB::table('ig_account_metrics')->insertOrIgnore($row)) {
                        $days[$row['date']] = true;
                    }
                }
            }
            $count['dias de métricas da conta'] = count($days);
        });

        Activity::log('sistema', 'recuperado', 'Dados recuperados do backup '.basename($file).': '
            .collect($count)->map(fn ($n, $k) => "{$n} {$k}")->join(', '));

        return $count;
    }
}
