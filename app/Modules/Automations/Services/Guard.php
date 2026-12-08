<?php

namespace App\Modules\Automations\Services;

use App\Modules\Accounts\Models\InstagramAccount;
use App\Support\Meta\MetaApiException;
use App\Support\System\Alerts;

/** Trata erros da Meta do mesmo jeito em comentários e DMs. Retorna true se é para parar a rodada. */
final class Guard
{
    public static function isPermissionError(MetaApiException $e): bool
    {
        return in_array($e->metaCode, [3, 10], true) || ($e->metaCode >= 200 && $e->metaCode <= 299);
    }

    public static function handle(MetaApiException $e, InstagramAccount $account, string $area): bool
    {
        if ($e->isAuthError()) {
            $account->markNeedsReconnect($e->getMessage());

            return true;
        }
        if ($e->isRateLimit()) {
            return true;
        }
        if (self::isPermissionError($e)) {
            [$title, $message] = $area === 'dm'
                ? ['Mensagens automáticas sem permissão', 'A Meta recusou o envio de mensagens: '.$e->getMessage().'. Confira as permissões instagram_manage_messages e pages_messaging no login do app e reconecte a conta. Para conversar com qualquer pessoa (não só testadores), o app precisa de Acesso Avançado aprovado pela Meta.']
                : ['Respostas automáticas sem permissão', 'A Meta recusou o acesso aos comentários: '.$e->getMessage().'. Adicione a permissão instagram_manage_comments na configuração do login do app e reconecte a conta.'];
            Alerts::raise('automacoes:permissao-'.$area, $title, $message);

            return true;
        }

        return false;
    }
}
