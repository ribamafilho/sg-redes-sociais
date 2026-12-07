<?php

namespace App\Support\Cron;

/**
 * Tarefa periódica de um módulo. Roda quando passou o intervalo desde a última execução,
 * então funciona mesmo se o cron da hospedagem chamar em horários irregulares.
 */
final class CronTask
{
    public function __construct(
        public readonly string $name,
        public readonly int $everyMinutes,
        public readonly string $command,
        public readonly array $arguments = [],
        public readonly ?int $notBeforeHour = null,
    ) {}
}
