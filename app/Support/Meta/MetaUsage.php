<?php

namespace App\Support\Meta;

use Illuminate\Support\Facades\Cache;

/**
 * Guarda o uso mais recente informado pela Meta (cabeçalhos X-App-Usage e
 * X-Business-Use-Case-Usage). As automações param sozinhas perto do limite,
 * para a conta nunca ser bloqueada por excesso de chamadas.
 */
final class MetaUsage
{
    private const KEY = 'meta:usage';

    /** Acima disto, automações (respostas, DMs) esperam. Publicações e coletas seguem. */
    public const AUTOMATION_LIMIT = 70;

    public static function record(int $percent): void
    {
        Cache::put(self::KEY, ['percent' => $percent, 'at' => now()->getTimestamp()], now()->addHours(2));
    }

    /** Uso atual em %, considerando que a Meta zera a janela em cerca de 1 hora. */
    public static function current(): int
    {
        $data = Cache::get(self::KEY);
        if (! $data || $data['at'] < now()->subHour()->getTimestamp()) {
            return 0;
        }

        return (int) $data['percent'];
    }

    public static function automationAllowed(): bool
    {
        return self::current() < self::AUTOMATION_LIMIT;
    }
}
