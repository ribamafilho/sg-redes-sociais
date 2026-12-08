<?php

namespace App\Modules\Hashtags\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Hashtags\Models\Hashtag;
use App\Modules\Hashtags\Models\HashtagMedia;
use App\Modules\Hashtags\Services\HashtagSyncService;
use App\Support\Meta\MetaApiException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HashtagController extends Controller
{
    public function __construct(private readonly HashtagSyncService $sync) {}

    public function index(Request $request): View|RedirectResponse
    {
        if (! $this->sync->viewer()) {
            return redirect()->route('accounts.index')->with('error', 'Conecte uma conta do Instagram para acompanhar hashtags.');
        }

        $hashtags = Hashtag::withCount('media')->orderBy('name')->get();
        $selected = $hashtags->firstWhere('name', $request->query('tag'));
        $source = $request->query('ver') === 'recentes' ? 'recent' : 'top';

        $posts = HashtagMedia::with('hashtag')
            ->when($selected, fn ($q) => $q->where('hashtag_id', $selected->id))
            ->where('source', $source)
            ->where('posted_at', '>=', now()->subDays($source === 'top' ? 30 : 2))
            ->get()
            ->sortByDesc(fn (HashtagMedia $m) => $m->interactions())
            ->unique('ig_media_id')
            ->take(24)
            ->values();

        return view('hashtags::index', [
            'hashtags' => $hashtags,
            'selected' => $selected,
            'source' => $source,
            'posts' => $posts,
            'used' => count(Hashtag::usedThisWeek()),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate(['names' => ['required', 'string', 'max:1000']], [], ['names' => 'hashtags']);
        $names = Hashtag::parse($request->input('names'));
        $invalid = array_filter($names, fn ($n) => ! Hashtag::isValid($n));
        if ($names === [] || $invalid) {
            return back()->withInput()->withErrors(['names' => $invalid ? 'Hashtags inválidas: #'.implode(', #', $invalid).'. Use só letras, números e _.' : 'Informe ao menos uma hashtag.']);
        }

        $new = array_values(array_diff($names, Hashtag::pluck('name')->all()));
        if (Hashtag::count() + count($new) > Hashtag::MAX_TRACKED) {
            return back()->withInput()->withErrors(['names' => sprintf('Dá para acompanhar até %d hashtags (a Meta permite 30 por semana).', Hashtag::MAX_TRACKED)]);
        }
        $fresh = array_diff($new, Hashtag::usedThisWeek());
        if (count($fresh) > $this->sync->remainingThisWeek()) {
            return back()->withInput()->withErrors(['names' => sprintf('Neste momento cabem só mais %d hashtags novas nesta semana (limite da Meta).', $this->sync->remainingThisWeek())]);
        }

        $viewer = $this->sync->viewer();
        $ok = 0;
        $blocked = 0;
        $errors = [];
        @set_time_limit(120);
        foreach ($new as $name) {
            $hashtag = Hashtag::create(['name' => $name]);
            try {
                $this->sync->sync($hashtag, $viewer);
            } catch (MetaApiException $e) {
                $errors[] = "#{$name}: a Meta limitou as consultas agora; a coleta será feita mais tarde.";

                continue;
            }
            $hashtag->refresh();
            match ($hashtag->status) {
                Hashtag::STATUS_ACTIVE => $ok++,
                Hashtag::STATUS_BLOCKED => $blocked++,
                default => $errors[] = "#{$name}: {$hashtag->last_error}",
            };
        }

        $redirect = redirect()->route('hashtags.index');
        if ($ok) {
            $redirect->with('status', $ok === 1 ? '1 hashtag adicionada.' : "{$ok} hashtags adicionadas.");
        }
        if ($blocked) {
            $redirect->with('status', ($blocked === 1 ? 'Hashtag guardada.' : "{$blocked} hashtags guardadas.")
                .' A coleta começa sozinha quando a Meta aprovar a busca por hashtag (veja abaixo).');
        }
        if ($errors) {
            $redirect->with('error', implode(' ', $errors));
        }

        return $redirect;
    }

    public function destroy(Hashtag $hashtag): RedirectResponse
    {
        $hashtag->delete();

        return redirect()->route('hashtags.index')->with('status', "#{$hashtag->name} removida. Ela continua contando no limite da semana em que foi consultada.");
    }
}
