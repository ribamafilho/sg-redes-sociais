<?php

namespace App\Modules\Competitors\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Competitors\Models\Competitor;
use App\Modules\Competitors\Models\CompetitorMedia;
use App\Modules\Competitors\Services\CompetitorAnalytics;
use App\Modules\Competitors\Services\CompetitorSyncService;
use App\Modules\Publishing\Models\MentionList;
use App\Support\Meta\MetaApiException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CompetitorController extends Controller
{
    private const PERIODS = [7, 30, 90];

    public function __construct(
        private readonly CompetitorSyncService $sync,
        private readonly CompetitorAnalytics $analytics,
    ) {}

    public function index(Request $request): View|RedirectResponse
    {
        if (! $this->sync->viewer()) {
            return redirect()->route('accounts.index')->with('error', 'Conecte uma conta do Instagram para acompanhar concorrentes.');
        }
        $this->sync->ensureOwnProfiles();
        $days = $this->days($request);

        $competitors = Competitor::with(['snapshots', 'media'])->orderByRaw('instagram_account_id is null')->orderBy('username')->get();
        $summaries = $competitors->filter(fn ($c) => $c->status === Competitor::STATUS_ACTIVE)
            ->map(fn ($c) => $this->analytics->summary($c, $days))->values();

        $own = $summaries->first(fn ($s) => $s['competitor']->isOwn());
        $rivals = $summaries->reject(fn ($s) => $s['competitor']->isOwn())->values();

        $rivalPosts = $this->postsSince($competitors->reject->isOwn(), $days);
        $heatmap = $this->analytics->heatmap($rivalPosts);

        return view('competitors::index', [
            'days' => $days,
            'periods' => self::PERIODS,
            'competitors' => $competitors,
            'summaries' => $summaries,
            'own' => $own,
            'rivals' => $rivals,
            'heatmap' => $heatmap,
            'topPosts' => $this->analytics->topPosts($rivalPosts),
            'takeaways' => $this->analytics->takeaways($own, $rivals->all(), $heatmap),
            'rivalCount' => $competitors->reject->isOwn()->count(),
        ]);
    }

    public function show(Request $request, Competitor $competitor): View
    {
        $days = $this->days($request);
        $competitor->load(['snapshots', 'media']);
        $posts = $this->postsSince(collect([$competitor]), $days);

        return view('competitors::show', [
            'competitor' => $competitor,
            'days' => $days,
            'periods' => self::PERIODS,
            'summary' => $this->analytics->summary($competitor, $days),
            'heatmap' => $this->analytics->heatmap($posts),
            'topPosts' => $this->analytics->topPosts($posts, 9),
            'followers' => $competitor->snapshots->filter(fn ($s) => $s->followers_count !== null)
                ->mapWithKeys(fn ($s) => [$s->date->toDateString() => (int) $s->followers_count])->all(),
            'recent' => $competitor->media->take(24),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['usernames' => ['required', 'string', 'max:2000']], [], ['usernames' => 'perfis']);
        $usernames = array_values(array_unique(MentionList::parseUsernames($request->input('usernames'))));
        $invalid = array_filter($usernames, fn ($u) => ! MentionList::isValidUsername($u));
        if ($usernames === [] || $invalid) {
            return back()->withInput()->withErrors(['usernames' => $invalid ? 'Perfis inválidos: @'.implode(', @', $invalid) : 'Informe ao menos um @.']);
        }

        $new = array_values(array_diff($usernames, Competitor::pluck('username')->all()));
        $room = Competitor::MAX - Competitor::rivals()->count();
        if (count($new) > $room) {
            return back()->withInput()->withErrors(['usernames' => sprintf('Dá para acompanhar até %d concorrentes. Ainda cabem %d.', Competitor::MAX, max($room, 0))]);
        }

        $viewer = $this->sync->viewer();
        $found = 0;
        $messages = [];
        @set_time_limit(120);
        foreach ($new as $username) {
            $competitor = Competitor::create(['username' => $username]);
            try {
                $this->sync->sync($competitor, $viewer, 4);
            } catch (MetaApiException $e) {
                $messages[] = "@{$username}: a Meta limitou as consultas agora; a coleta será feita automaticamente mais tarde.";

                continue;
            }
            $competitor->refresh();
            if ($competitor->status === Competitor::STATUS_ACTIVE) {
                $found++;
            } else {
                $messages[] = "@{$username}: {$competitor->last_error}";
            }
        }

        $redirect = redirect()->route('competitors.index');
        if ($found) {
            $redirect->with('status', $found === 1 ? '1 perfil adicionado.' : "{$found} perfis adicionados.");
        }
        if ($messages) {
            $redirect->with('error', implode(' ', $messages));
        }
        if (! $found && ! $messages) {
            $redirect->with('status', 'Esses perfis já estavam na lista.');
        }

        return $redirect;
    }

    public function refresh(Competitor $competitor): RedirectResponse
    {
        try {
            $this->sync->sync($competitor, $this->sync->viewer(), $competitor->last_synced_at ? 1 : 4);
        } catch (MetaApiException $e) {
            return back()->with('error', 'A Meta não respondeu agora: '.$e->getMessage());
        }
        $competitor->refresh();

        return back()->with($competitor->status === Competitor::STATUS_ACTIVE ? 'status' : 'error',
            $competitor->status === Competitor::STATUS_ACTIVE ? "@{$competitor->username} atualizado." : $competitor->last_error);
    }

    public function destroy(Competitor $competitor): RedirectResponse
    {
        if ($competitor->isOwn()) {
            return back()->with('error', 'A sua própria conta fica sempre no comparativo.');
        }
        $competitor->delete();

        return redirect()->route('competitors.index')->with('status', "@{$competitor->username} removido.");
    }

    private function days(Request $request): int
    {
        $days = (int) $request->query('dias', 30);

        return in_array($days, self::PERIODS, true) ? $days : 30;
    }

    private function postsSince($competitors, int $days)
    {
        $since = now()->subDays($days);

        return $competitors->flatMap(fn (Competitor $c) => $c->media
            ->filter(fn (CompetitorMedia $m) => $m->posted_at && $m->posted_at->gte($since))
            ->each(fn (CompetitorMedia $m) => $m->setRelation('competitor', $c)))
            ->values();
    }
}
