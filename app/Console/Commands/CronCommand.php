<?php

namespace App\Console\Commands;

use App\Support\Cron\CronRunner;
use Illuminate\Console\Command;

class CronCommand extends Command
{
    protected $signature = 'app:cron {--status : Só mostra quando cada tarefa rodou pela última vez}';

    protected $description = 'Roda as tarefas periódicas que estiverem na hora (para usar no cron)';

    public function handle(CronRunner $runner): int
    {
        if ($this->option('status')) {
            $this->table(['Tarefa', 'Intervalo', 'Última execução'], collect($runner->tasks())->map(fn ($t) => [
                $t->name,
                $t->everyMinutes.' min',
                $runner->lastRun($t)?->format('d/m/Y H:i') ?? 'nunca',
            ])->values()->all());

            return self::SUCCESS;
        }

        $result = $runner->runDue();
        if ($result['skipped']) {
            $this->warn('Outra execução ainda está em andamento.');

            return self::SUCCESS;
        }

        $this->info('Executadas: '.($result['ran'] ? implode(', ', $result['ran']) : 'nenhuma'));
        if ($result['failed']) {
            $this->error('Com falha: '.implode(', ', $result['failed']));

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
