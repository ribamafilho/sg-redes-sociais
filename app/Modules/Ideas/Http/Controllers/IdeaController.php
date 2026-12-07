<?php

namespace App\Modules\Ideas\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Ideas\Models\ContentProfile;
use App\Modules\Ideas\Models\Idea;
use App\Modules\Ideas\Models\IdeaBatch;
use App\Modules\Ideas\Services\IdeaGenerator;
use App\Modules\Ideas\Services\IdeaSources;
use App\Support\Ai\AiClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class IdeaController extends Controller
{
    public function index(Request $request, AiClient $ai, IdeaSources $sources): View
    {
        $status = $request->query('situacao');
        $ideas = Idea::with('batch')
            ->when($status && array_key_exists($status, Idea::STATUSES), fn ($q) => $q->where('status', $status),
                fn ($q) => $q->where('status', '!=', 'discarded'))
            ->latest()
            ->paginate(12)
            ->withQueryString();

        return view('ideas::index', [
            'ideas' => $ideas,
            'status' => $status,
            'running' => IdeaBatch::whereIn('status', [IdeaBatch::STATUS_PENDING, IdeaBatch::STATUS_PROCESSING])->latest()->first(),
            'lastFailed' => IdeaBatch::latest()->first()?->status === IdeaBatch::STATUS_FAILED ? IdeaBatch::latest()->first() : null,
            'configured' => $ai->isConfigured(),
            'profile' => ContentProfile::current(),
            'counts' => $sources->collect()['counts'],
        ]);
    }

    public function generate(Request $request, IdeaGenerator $generator, AiClient $ai): RedirectResponse
    {
        if (! $ai->isConfigured()) {
            return back()->with('error', 'Configure a chave da IA (ANTHROPIC_API_KEY) no .env do servidor para gerar ideias.');
        }
        if (! ContentProfile::first()) {
            return redirect()->route('ideas.profile')->with('error', 'Antes da primeira geração, confira o perfil do seu nicho e salve.');
        }
        $data = $request->validate([
            'focus' => ['nullable', 'string', 'max:255'],
            'count' => ['nullable', 'integer', 'min:1', 'max:8'],
        ]);
        if (IdeaBatch::whereIn('status', [IdeaBatch::STATUS_PENDING, IdeaBatch::STATUS_PROCESSING])->exists()) {
            return back()->with('error', 'Já há ideias sendo geradas. Aguarde terminar.');
        }

        $batch = IdeaBatch::create([
            'focus' => $data['focus'] ?? null,
            'count' => $data['count'] ?? ContentProfile::current()->ideas_per_batch,
            'created_by' => $request->user()?->id,
        ]);

        // Gera depois de devolver a página, para não deixar o navegador esperando.
        // Se a hospedagem interromper, o cron conclui o lote.
        app()->terminating(function () use ($generator, $batch) {
            @set_time_limit(300);
            ignore_user_abort(true);
            if ($batch->fresh()->status === IdeaBatch::STATUS_PENDING) {
                $generator->run($batch->fresh());
            }
        });

        return redirect()->route('ideas.index')->with('status', 'Gerando ideias. Leva de 1 a 3 minutos; esta página atualiza sozinha.');
    }

    public function show(Idea $idea): View
    {
        return view('ideas::show', ['idea' => $idea]);
    }

    public function setStatus(Request $request, Idea $idea): RedirectResponse
    {
        $request->validate(['status' => ['required', 'in:'.implode(',', array_keys(Idea::STATUSES))]]);
        $idea->update(['status' => $request->input('status')]);

        return back()->with('status', 'Ideia marcada como “'.$idea->statusLabel().'”.');
    }

    public function profile(): View
    {
        return view('ideas::profile', ['profile' => ContentProfile::current()]);
    }

    public function saveProfile(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'business' => ['required', 'string', 'max:2000'],
            'audience' => ['nullable', 'string', 'max:2000'],
            'region' => ['nullable', 'string', 'max:255'],
            'tone' => ['nullable', 'string', 'max:2000'],
            'offer' => ['nullable', 'string', 'max:1000'],
            'avoid' => ['nullable', 'string', 'max:2000'],
            'ideas_per_batch' => ['required', 'integer', 'min:1', 'max:8'],
        ], [], ['business' => 'negócio']);
        $data['weekly_auto'] = $request->boolean('weekly_auto');

        $profile = ContentProfile::first();
        $profile ? $profile->update($data) : ContentProfile::create($data);

        return redirect()->route('ideas.index')->with('status', 'Perfil do nicho salvo.');
    }
}
