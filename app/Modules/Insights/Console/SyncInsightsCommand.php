<?php

namespace App\Modules\Insights\Console;

use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Insights\Services\InsightsSyncService;
use Illuminate\Console\Command;

class SyncInsightsCommand extends Command
{
    protected $signature = 'instagram:sync-insights
        {--account= : ID interno ou @usuario de uma conta específica}
        {--account-days=3 : Dias de métricas da conta a buscar}
        {--media-days=7 : Atualiza insights dos posts publicados nesse intervalo}';

    protected $description = 'Coleta insights das contas do Instagram conectadas';

    public function handle(InstagramAccountsQuery $query, InsightsSyncService $sync): int
    {
        $accounts = $query->resolve($this->option('account'));

        if ($accounts->isEmpty()) {
            $this->warn('Nenhuma conta ativa para sincronizar.');

            return self::SUCCESS;
        }

        $failed = false;
        foreach ($accounts as $account) {
            $r = $sync->sync($account, (int) $this->option('account-days'), (int) $this->option('media-days'));
            $this->info(sprintf(
                '@%s: %d métricas da conta, %d mídias (%d com insights), %d stories',
                $account->username, $r['account_metrics'], $r['media'], $r['media_insights'], $r['stories'],
            ));
            foreach ($r['errors'] as $error) {
                $this->warn('  '.$error);
            }
            $failed = $failed || $account->fresh()->status !== InstagramAccount::STATUS_ACTIVE;
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}
