<?php

namespace App\Support\System;

use App\Modules\System\Models\SystemAlert;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Alertas do sistema. Cada problema tem uma chave: repetições só somam no mesmo alerta,
 * e o e-mail (se configurado) sai no máximo a cada 6 horas por problema.
 */
final class Alerts
{
    public const WARNING = 'warning';

    public const CRITICAL = 'critical';

    public static function raise(string $key, string $title, string $message, string $level = self::WARNING): void
    {
        try {
            $alert = SystemAlert::firstWhere('key', $key);
            if ($alert && ! $alert->resolved_at) {
                $alert->update(['occurrences' => $alert->occurrences + 1, 'last_seen_at' => now(), 'message' => $message, 'level' => $level]);
            } elseif ($alert) {
                $alert->update(['occurrences' => 1, 'last_seen_at' => now(), 'message' => $message, 'level' => $level, 'title' => $title, 'resolved_at' => null]);
            } else {
                $alert = SystemAlert::create(['key' => $key, 'title' => $title, 'message' => $message, 'level' => $level, 'last_seen_at' => now()]);
            }
            Log::warning("Alerta: {$title}", ['key' => $key, 'message' => $message]);
            self::email($alert);
        } catch (Throwable $e) {
            Log::error('Falha ao registrar alerta', ['key' => $key, 'error' => $e->getMessage()]);
        }
    }

    public static function resolve(string $key): void
    {
        try {
            SystemAlert::where('key', $key)->whereNull('resolved_at')->update(['resolved_at' => now()]);
        } catch (Throwable) {
        }
    }

    private static function email(SystemAlert $alert): void
    {
        $to = config('system.alert_email');
        if (! $to || config('mail.default') === 'log' || ($alert->emailed_at && $alert->emailed_at->gt(now()->subHours(6)))) {
            return;
        }
        try {
            $body = "{$alert->message}\n\nVeja em: ".rtrim(config('app.url'), '/')."/sistema\n\n— SG Redes Sociais";
            Mail::raw($body, fn ($m) => $m->to($to)->subject('[SG Redes Sociais] '.$alert->title));
            $alert->update(['emailed_at' => now()]);
        } catch (Throwable $e) {
            Log::error('Falha ao enviar e-mail de alerta', ['error' => $e->getMessage()]);
        }
    }
}
