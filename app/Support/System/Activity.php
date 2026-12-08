<?php

namespace App\Support\System;

use App\Modules\System\Models\ActivityLog;
use Throwable;

/** Registra no histórico o que o sistema fez. Nunca derruba quem chamou. */
final class Activity
{
    public static function log(string $module, string $action, string $description, array $context = []): void
    {
        try {
            ActivityLog::create([
                'module' => $module,
                'action' => $action,
                'description' => mb_substr($description, 0, 2000),
                'context' => $context ?: null,
                'created_at' => now(),
            ]);
        } catch (Throwable) {
            // O histórico é auxiliar: se falhar, a ação principal continua.
        }
    }
}
