<?php

namespace App\Modules\Automations\Console;

use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Automations\Models\AutomationSetting;
use App\Modules\Automations\Models\CommentAction;
use App\Modules\Automations\Services\CommentAutomation;
use App\Modules\Automations\Services\DmAutomation;
use App\Modules\Automations\Services\Guard;
use App\Support\Meta\MetaApiException;
use App\Support\Meta\MetaUsage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

class RunAutomationsCommand extends Command
{
    protected $signature = 'automations:run';

    protected $description = 'Lê comentários e mensagens novas e envia as respostas que já chegaram na hora';

    public function handle(CommentAutomation $comments, DmAutomation $dms): int
    {
        $settings = AutomationSetting::current();
        if (! $settings->comments_enabled && ! $settings->dm_enabled) {
            return self::SUCCESS;
        }

        if (MetaUsage::automationAllowed()) {
            foreach (InstagramAccount::active()->get() as $account) {
                // Comentários: no máximo a cada 4 minutos, para economizar chamadas à Meta.
                if ($settings->comments_enabled && Cache::add("automacoes:leitura-comentarios:{$account->id}", 1, 240)) {
                    $this->safely($account, 'comentarios', fn () => $comments->poll($account, $settings));
                }
                if ($settings->dm_enabled) {
                    $this->safely($account, 'dm', fn () => $dms->poll($account, $settings));
                }
            }
        }

        $sentComments = $settings->comments_enabled ? $comments->execute($settings) : 0;
        $sentDms = $settings->dm_enabled ? $dms->execute($settings) : 0;

        if (Cache::add('automacoes:limpeza', 1, 86400)) {
            CommentAction::whereIn('status', [CommentAction::IGNORED, CommentAction::SKIPPED])
                ->where('created_at', '<', now()->subDays(60))->delete();
        }

        $this->info("Comentários respondidos: {$sentComments}. Mensagens enviadas: {$sentDms}.");

        return self::SUCCESS;
    }

    private function safely(InstagramAccount $account, string $area, callable $fn): void
    {
        try {
            $fn();
        } catch (MetaApiException $e) {
            if (! Guard::handle($e, $account, $area)) {
                Log::warning("Automações ({$area}): falha ao ler da Meta", ['error' => $e->getMessage()]);
            }
        }
    }
}
