<?php

namespace App\Modules\Accounts\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Accounts\Services\MetaOAuthService;
use App\Support\Meta\MetaApiException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;

class MetaConnectController extends Controller
{
    public function __construct(private readonly MetaOAuthService $oauth) {}

    public function index(): View
    {
        return view('accounts::index', [
            'accounts' => InstagramAccount::orderBy('username')->get(),
            'configured' => filled(config('meta.app_id')) && filled(config('meta.app_secret')),
        ]);
    }

    public function redirect(Request $request): RedirectResponse
    {
        if (blank(config('meta.app_id')) || blank(config('meta.app_secret'))) {
            return redirect()->route('accounts.index')
                ->with('error', 'Preencha META_APP_ID e META_APP_SECRET no arquivo .env antes de conectar.');
        }

        $state = Str::random(40);
        $request->session()->put('meta_oauth_state', $state);

        return redirect()->away($this->oauth->authorizationUrl($state, route('accounts.callback')));
    }

    public function callback(Request $request): RedirectResponse
    {
        $expected = $request->session()->pull('meta_oauth_state');
        if (! $expected || ! hash_equals($expected, (string) $request->query('state'))) {
            return redirect()->route('accounts.index')->with('error', 'Sessão de login inválida. Tente conectar de novo.');
        }

        if ($request->filled('error')) {
            return redirect()->route('accounts.index')
                ->with('error', 'Login cancelado na Meta: '.$request->query('error_description', $request->query('error')));
        }

        $code = (string) $request->query('code');
        if ($code === '') {
            return redirect()->route('accounts.index')->with('error', 'A Meta não retornou o código de autorização.');
        }

        try {
            $token = $this->oauth->exchangeCode($code, route('accounts.callback'));
            $accounts = $this->oauth->syncAccounts($token['token'], $request->user()?->id);
        } catch (MetaApiException $e) {
            Log::error('Falha ao conectar conta Meta', ['error' => $e->getMessage(), 'code' => $e->metaCode]);

            return redirect()->route('accounts.index')->with('error', 'A Meta recusou a conexão: '.$e->getMessage());
        }

        if ($accounts === []) {
            return redirect()->route('accounts.index')->with('error',
                'Nenhuma conta profissional do Instagram ligada a uma Página foi encontrada. '
                .'Verifique se a conta é Profissional e está vinculada à Página do Facebook.');
        }

        $names = collect($accounts)->map(fn ($a) => '@'.$a->username)->implode(', ');

        return redirect()->route('accounts.index')->with('status', "Conta conectada: {$names}.");
    }

    public function destroy(InstagramAccount $account): RedirectResponse
    {
        // Não apaga: agendamentos, publicações e histórico continuam guardados.
        // Ao conectar de novo a mesma conta, tudo volta a funcionar de onde parou.
        $account->update(['status' => InstagramAccount::STATUS_DISCONNECTED, 'last_error' => null]);
        \App\Support\System\Alerts::resolve('conta:'.$account->id);
        \App\Support\System\Activity::log('contas', 'desconectada', "@{$account->username} desconectada por você (dados mantidos)");

        return redirect()->route('accounts.index')->with('status', "Conta @{$account->username} desconectada. Agendamentos e histórico foram mantidos e voltam a valer quando você conectar de novo.");
    }
}
