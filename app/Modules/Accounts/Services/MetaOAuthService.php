<?php

namespace App\Modules\Accounts\Services;

use App\Modules\Accounts\Models\InstagramAccount;
use App\Support\Meta\GraphClient;
use Illuminate\Support\Carbon;

/**
 * Fluxo do Facebook Login for Business para conectar contas profissionais do Instagram.
 */
class MetaOAuthService
{
    public function __construct(private readonly GraphClient $graph) {}

    public function authorizationUrl(string $state, string $redirectUri): string
    {
        $params = [
            'client_id' => config('meta.app_id'),
            'redirect_uri' => $redirectUri,
            'state' => $state,
            'response_type' => 'code',
        ];

        if ($configId = config('meta.config_id')) {
            $params['config_id'] = $configId;
        } else {
            $params['scope'] = implode(',', config('meta.scopes'));
        }

        return rtrim(config('meta.dialog_url'), '/').'/'.config('meta.graph_version')
            .'/dialog/oauth?'.http_build_query($params);
    }

    /**
     * Troca o "code" do login por um token de usuário de longa duração.
     *
     * @return array{token: string, expires_at: ?Carbon}
     */
    public function exchangeCode(string $code, string $redirectUri): array
    {
        $short = $this->graph->get('oauth/access_token', [
            'client_id' => config('meta.app_id'),
            'client_secret' => config('meta.app_secret'),
            'redirect_uri' => $redirectUri,
            'code' => $code,
        ]);

        $long = $this->graph->get('oauth/access_token', [
            'grant_type' => 'fb_exchange_token',
            'client_id' => config('meta.app_id'),
            'client_secret' => config('meta.app_secret'),
            'fb_exchange_token' => $short['access_token'],
        ]);

        return [
            'token' => $long['access_token'],
            'expires_at' => isset($long['expires_in']) ? now()->addSeconds((int) $long['expires_in']) : null,
        ];
    }

    /**
     * Busca as Páginas do usuário que têm conta do Instagram ligada e salva cada conta.
     * O token de Página obtido a partir de um token de usuário de longa duração não expira.
     *
     * @return list<InstagramAccount>
     */
    public function syncAccounts(string $userToken, ?int $userId = null): array
    {
        $pages = $this->graph->getAllPages('me/accounts', [
            'fields' => 'id,name,access_token,instagram_business_account'
                .'{id,username,name,profile_picture_url,followers_count,media_count}',
            'limit' => 50,
        ], $userToken);

        $accounts = [];
        foreach ($pages as $page) {
            $ig = $page['instagram_business_account'] ?? null;
            if (! $ig || empty($page['access_token'])) {
                continue;
            }

            $accounts[] = $account = InstagramAccount::updateOrCreate(
                ['ig_user_id' => $ig['id']],
                [
                    'username' => $ig['username'] ?? $ig['id'],
                    'name' => $ig['name'] ?? null,
                    'profile_picture_url' => $ig['profile_picture_url'] ?? null,
                    'followers_count' => $ig['followers_count'] ?? null,
                    'media_count' => $ig['media_count'] ?? null,
                    'page_id' => $page['id'],
                    'page_name' => $page['name'] ?? null,
                    'access_token' => $page['access_token'],
                    'token_expires_at' => null,
                    'status' => InstagramAccount::STATUS_ACTIVE,
                    'last_error' => null,
                    'connected_by' => $userId,
                ],
            );
            \App\Support\System\Alerts::resolve('conta:'.$account->id);
            \App\Support\System\Activity::log('contas', 'conectada', "@{$account->username} conectada");
        }

        return $accounts;
    }
}
