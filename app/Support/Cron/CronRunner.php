<?php

namespace App\Support\Cron;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Executa as tarefas periódicas dos módulos. É chamado a cada poucos minutos pelo cron
 * (comando app:cron ou endereço /cron) e decide sozinho o que está na hora de rodar.
 */
class CronRunner
{
    /** Tolerância para o cron chegar um pouco antes do intervalo exato. */
    private const TOLERANCE_MINUTES = 2;

    /** @var array<string, CronTask> */
    private array $tasks = [];

    public function register(CronTask $task): void
    {
        $this->tasks[$task->name] = $task;
    }

    /** @return array<string, CronTask> */
    public function tasks(): array
    {
        return $this->tasks;
    }

    /**
     * @return array{ran: list<string>, skipped: bool, failed: list<string>}
     */
    public function runDue(?Carbon $now = null): array
    {
        $now ??= now();
        $result = ['ran' => [], 'skipped' => false, 'failed' => []];

        // Sinal de vida: a tela mostra um aviso se o cron parar de chamar o sistema.
        Cache::forever('cron:heartbeat', $now->getTimestamp());

        $lock = Cache::lock('cron:running', 15 * 60);
        if (! $lock->get()) {
            $result['skipped'] = true;

            return $result;
        }

        try {
            foreach ($this->tasks as $task) {
                if (! $this->isDue($task, $now)) {
                    continue;
                }
                // Marca antes de rodar para que uma falha não faça a tarefa repetir a cada minuto.
                Cache::forever($this->key($task), $now->getTimestamp());
                try {
                    $exit = Artisan::call($task->command, $task->arguments);
                    $exit === 0 ? $result['ran'][] = $task->name : $result['failed'][] = $task->name;
                } catch (Throwable $e) {
                    Log::error("Tarefa {$task->name} falhou", ['error' => $e->getMessage()]);
                    $result['failed'][] = $task->name;
                }
            }
        } finally {
            $lock->release();
        }

        return $result;
    }

    public function isDue(CronTask $task, Carbon $now): bool
    {
        if ($task->notBeforeHour !== null && $now->hour < $task->notBeforeHour) {
            return false;
        }

        $last = Cache::get($this->key($task));
        if ($last === null) {
            return true;
        }

        $minutes = ($now->getTimestamp() - (int) $last) / 60;

        return $minutes >= $task->everyMinutes - self::TOLERANCE_MINUTES;
    }

    /** Última vez que o cron chamou o sistema (qualquer tarefa). */
    public function heartbeat(): ?Carbon
    {
        $last = Cache::get('cron:heartbeat');

        return $last === null ? null : Carbon::createFromTimestamp((int) $last, config('app.timezone'));
    }

    public function lastRun(CronTask $task): ?Carbon
    {
        $last = Cache::get($this->key($task));

        return $last === null ? null : Carbon::createFromTimestamp((int) $last, config('app.timezone'));
    }

    private function key(CronTask $task): string
    {
        return 'cron:last:'.$task->name;
    }
}
