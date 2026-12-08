<?php

namespace App\Modules\Automations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Automations\Models\AutomationSetting;
use App\Modules\Automations\Models\CommentAction;
use App\Modules\Automations\Models\CommentRule;
use App\Modules\Automations\Models\DmAction;
use App\Modules\Automations\Models\DmFlow;
use App\Support\Meta\MetaUsage;
use App\Support\System\Activity;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AutomationController extends Controller
{
    public const TABS = ['comentarios' => 'Comentários', 'direct' => 'Direct', 'ajustes' => 'Ritmo e limites'];

    public function index(Request $request): View
    {
        $tab = array_key_exists($request->query('aba'), self::TABS) ? $request->query('aba') : 'comentarios';
        $settings = AutomationSetting::current();

        return view('automations::index', [
            'tab' => $tab,
            'settings' => $settings,
            'account' => InstagramAccount::query()->orderByDesc('id')->first(),
            'paused' => ! MetaUsage::automationAllowed(),
            'stats' => [
                'pending' => CommentAction::where('status', CommentAction::PENDING)->count(),
                'repliedToday' => CommentAction::where('status', CommentAction::DONE)->where('done_at', '>=', now()->startOfDay())->count(),
                'repliedHour' => CommentAction::where('status', CommentAction::DONE)->whereNotNull('reply_text')->where('done_at', '>=', now()->subHour())->count(),
                'dmsToday' => DmAction::where('status', CommentAction::DONE)->where('done_at', '>=', now()->startOfDay())->count(),
                'nextDue' => CommentAction::where('status', CommentAction::PENDING)->min('due_at'),
            ],
            'rules' => CommentRule::ordered()->get(),
            'flows' => DmFlow::orderBy('id')->get(),
            'comments' => $tab === 'comentarios'
                ? CommentAction::with('rule')->when($request->query('status'), fn ($q, $s) => $q->where('status', $s))
                    ->orderByRaw('case when status = ? then 0 else 1 end', [CommentAction::PENDING])->latest('id')->paginate(15)->withQueryString()
                : null,
            'dms' => $tab === 'direct' ? DmAction::with('conversation', 'flow')->latest('id')->paginate(15)->withQueryString() : null,
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'reply_min_minutes' => ['required', 'integer', 'min:1', 'max:720'],
            'reply_max_minutes' => ['required', 'integer', 'min:1', 'max:1440', 'gte:reply_min_minutes'],
            'dm_min_seconds' => ['required', 'integer', 'min:10', 'max:3600'],
            'dm_max_seconds' => ['required', 'integer', 'min:10', 'max:7200', 'gte:dm_min_seconds'],
            'hourly_limit' => ['required', 'integer', 'min:1', 'max:60'],
            'daily_limit' => ['required', 'integer', 'min:1', 'max:300', 'gte:hourly_limit'],
            'quiet_start' => ['nullable', 'integer', 'min:0', 'max:23'],
            'quiet_end' => ['nullable', 'integer', 'min:0', 'max:23'],
            'lookback_days' => ['required', 'integer', 'min:1', 'max:30'],
        ], [], [
            'reply_min_minutes' => 'atraso mínimo', 'reply_max_minutes' => 'atraso máximo',
            'dm_min_seconds' => 'espera mínima no Direct', 'dm_max_seconds' => 'espera máxima no Direct',
            'hourly_limit' => 'limite por hora', 'daily_limit' => 'limite por dia', 'lookback_days' => 'posts dos últimos dias',
        ]);
        $data['once_per_user'] = $request->boolean('once_per_user');
        if (($data['quiet_start'] ?? null) === null || ($data['quiet_end'] ?? null) === null) {
            $data['quiet_start'] = $data['quiet_end'] = null;
        }
        AutomationSetting::current()->update($data);

        return redirect()->route('automations.index', ['aba' => 'ajustes'])->with('status', 'Ritmo e limites salvos.');
    }

    public function toggle(Request $request, string $area): RedirectResponse
    {
        abort_unless(in_array($area, ['comentarios', 'direct'], true), 404);
        $settings = AutomationSetting::current();
        [$flag, $since] = $area === 'comentarios' ? ['comments_enabled', 'comments_enabled_at'] : ['dm_enabled', 'dm_enabled_at'];
        $on = ! $settings->{$flag};
        // Ao ligar, só vale o que chegar daqui para frente: nada de responder comentários antigos em massa.
        $settings->update([$flag => $on, $since => $on ? now() : $settings->{$since}]);
        Activity::log('automacoes', $on ? 'ligada' : 'desligada', ($area === 'comentarios' ? 'Respostas em comentários ' : 'Fluxos do Direct ').($on ? 'ligadas' : 'desligadas'));

        return back()->with('status', $on
            ? ($area === 'comentarios' ? 'Respostas automáticas ligadas. Valem para comentários feitos a partir de agora.' : 'Fluxos do Direct ligados. Valem para mensagens recebidas a partir de agora.')
            : 'Automação desligada.');
    }

    public function cancelComment(CommentAction $action): RedirectResponse
    {
        if ($action->status === CommentAction::PENDING) {
            $action->update(['status' => CommentAction::SKIPPED, 'error' => 'Cancelado por você.']);
        }

        return back()->with('status', 'Resposta cancelada.');
    }
}
