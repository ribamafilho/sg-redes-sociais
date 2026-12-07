<?php

namespace App\Modules\Insights\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Insights\Models\AccountMetric;
use App\Modules\Insights\Models\Media;
use App\Modules\Insights\Services\InsightsSyncService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public const PERIODS = [7, 28, 90];

    public function index(Request $request): View|RedirectResponse
    {
        $accounts = InstagramAccount::orderBy('username')->get();
        if ($accounts->isEmpty()) {
            return redirect()->route('accounts.index');
        }

        $account = $accounts->firstWhere('id', (int) $request->query('conta')) ?? $accounts->first();
        $days = in_array((int) $request->query('dias'), self::PERIODS, true) ? (int) $request->query('dias') : 28;
        $since = today()->subDays($days - 1);

        $metrics = AccountMetric::where('instagram_account_id', $account->id)
            ->where('date', '>=', $since->toDateString())
            ->orderBy('date')
            ->get();

        $totals = $metrics->where('metric', '!=', 'followers')->groupBy('metric')->map->sum('value');

        // Mesmo número de dias logo antes, para comparar.
        $previousTotals = AccountMetric::where('instagram_account_id', $account->id)
            ->where('metric', '!=', 'followers')
            ->whereBetween('date', [$since->copy()->subDays($days)->toDateString(), $since->copy()->subDay()->toDateString()])
            ->get()->groupBy('metric')->map->sum('value');

        $series = fn (string $metric) => $metrics->where('metric', $metric)
            ->mapWithKeys(fn ($m) => [$m->date->toDateString() => $m->value])->all();
        $daily = $metrics->groupBy(fn ($m) => $m->date->toDateString())
            ->map(fn ($rows) => $rows->pluck('value', 'metric'))
            ->sortKeysDesc();

        $followers = $metrics->where('metric', 'followers')->sortBy('date');
        $followersGrowth = $followers->count() > 1 ? $followers->last()->value - $followers->first()->value : null;

        $posts = Media::with('metrics')
            ->where('instagram_account_id', $account->id)
            ->where('media_product_type', '!=', 'STORY')
            ->where('posted_at', '>=', $since)
            ->get()
            ->sortByDesc(fn (Media $m) => $m->metric('total_interactions') ?? ($m->like_count + $m->comments_count))
            ->values();

        $stories = Media::with('metrics')
            ->where('instagram_account_id', $account->id)
            ->where('media_product_type', 'STORY')
            ->where('posted_at', '>=', now()->subDays(7))
            ->orderByDesc('posted_at')
            ->get();

        return view('insights::dashboard', compact(
            'accounts', 'account', 'days', 'totals', 'previousTotals', 'daily', 'followersGrowth', 'posts', 'stories',
        ) + [
            'periods' => self::PERIODS,
            'reachSeries' => $series('reach'),
            'viewsSeries' => $series('views'),
            'followersSeries' => $series('followers'),
            'interactionsSeries' => $series('total_interactions'),
        ]);
    }

    public function sync(InstagramAccount $account, InsightsSyncService $sync): RedirectResponse
    {
        @set_time_limit(120);
        $result = $sync->sync($account, accountDays: 3, mediaDays: 30);

        $back = redirect()->route('dashboard', ['conta' => $account->id]);
        if ($account->fresh()->status !== InstagramAccount::STATUS_ACTIVE) {
            return $back->with('error', 'A Meta recusou o acesso. Reconecte a conta em Contas.');
        }
        if ($result['errors'] !== []) {
            return $back->with('error', 'Sincronizado com avisos: '.implode(' | ', array_slice($result['errors'], 0, 3)));
        }

        return $back->with('status', "Insights atualizados: {$result['media']} publicações e {$result['stories']} stories.");
    }
}
