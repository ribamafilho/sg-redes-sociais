<?php

namespace App\Modules\System\Console;

use App\Modules\Accounts\Models\InstagramAccount;
use App\Support\Meta\GraphClient;
use App\Support\Meta\MetaApiException;
use App\Support\Meta\MetaUsage;
use App\Support\System\Alerts;
use Illuminate\Console\Command;

/** Verificação periódica: conexão com a Meta, uso da API e backups. Abre e fecha alertas. */
class HealthCheckCommand extends Command
{
    protected $signature = 'app:health';

    protected $description = 'Confere a saúde do sistema e atualiza os alertas';

    public function handle(GraphClient $graph): int
    {
        foreach (InstagramAccount::where('status', '!=', InstagramAccount::STATUS_DISCONNECTED)->get() as $account) {
            $key = 'conta:'.$account->id;
            if ($account->status === InstagramAccount::STATUS_ACTIVE) {
                try {
                    $graph->get($account->ig_user_id, ['fields' => 'username'], $account->access_token);
                } catch (MetaApiException $e) {
                    if ($e->isAuthError()) {
                        $account->markNeedsReconnect($e->getMessage());
                    } elseif (! $e->isRateLimit()) {
                        Alerts::raise($key.':conexao', 'Falha ao falar com a Meta', "@{$account->username}: {$e->getMessage()}");
                    }
                }
            }
            if ($account->fresh()->status !== InstagramAccount::STATUS_ACTIVE) {
                Alerts::raise($key, 'Conta precisa ser reconectada',
                    "A Meta recusou o acesso de @{$account->username}. Publicações e automações estão paradas até reconectar em Contas.", Alerts::CRITICAL);
            } else {
                Alerts::resolve($key);
                Alerts::resolve($key.':conexao');
            }
        }

        $usage = MetaUsage::current();
        if ($usage >= MetaUsage::AUTOMATION_LIMIT) {
            Alerts::raise('meta:uso', 'Uso da API da Meta alto', "A Meta informou {$usage}% do limite de uso. As automações pausaram sozinhas e voltam quando o uso cair.");
        } else {
            Alerts::resolve('meta:uso');
        }

        $latest = collect(glob(BackupCommand::dir().'/backup-*.json.gz') ?: [])->map(fn ($f) => filemtime($f))->max();
        if (! $latest || $latest < now()->subHours(50)->getTimestamp()) {
            Alerts::raise('backup:atrasado', 'Backup atrasado', 'Não há backup do banco nos últimos 2 dias.');
        } else {
            Alerts::resolve('backup:atrasado');
        }

        $this->info('Verificação concluída.');

        return self::SUCCESS;
    }
}
