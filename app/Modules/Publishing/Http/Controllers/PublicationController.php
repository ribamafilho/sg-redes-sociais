<?php

namespace App\Modules\Publishing\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Publishing\Models\MentionList;
use App\Modules\Publishing\Models\Publication;
use App\Modules\Publishing\Services\ChunkedUploads;
use App\Modules\Publishing\Services\MediaStorage;
use App\Modules\Publishing\Services\PublishingService;
use App\Support\Meta\GraphClient;
use App\Support\Meta\MetaApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class PublicationController extends Controller
{
    private const MAX_CAPTION = 2200;

    private const MAX_HASHTAGS = 30;

    public function __construct(
        private readonly MediaStorage $storage,
        private readonly PublishingService $publisher,
    ) {}

    public function index(): View|RedirectResponse
    {
        if (InstagramAccount::count() === 0) {
            return redirect()->route('accounts.index');
        }

        $upcoming = Publication::with('items', 'account')
            ->whereIn('status', [Publication::STATUS_SCHEDULED, Publication::STATUS_PROCESSING, Publication::STATUS_FAILED])
            ->orderBy('scheduled_at')
            ->get();

        $recent = Publication::with('items', 'account')
            ->whereIn('status', [Publication::STATUS_PUBLISHED, Publication::STATUS_CANCELLED])
            ->latest('scheduled_at')
            ->limit(30)
            ->get();

        return view('publishing::index', compact('upcoming', 'recent'));
    }

    public function create(Request $request): View|RedirectResponse
    {
        $accounts = InstagramAccount::active()->orderBy('username')->get();
        if ($accounts->isEmpty()) {
            return redirect()->route('accounts.index')->with('error', 'Conecte uma conta do Instagram antes de publicar.');
        }

        return view('publishing::form', [
            // Vindo de uma ideia de conteúdo: já preenche tipo e legenda.
            'publication' => new Publication([
                'type' => array_key_exists((string) $request->query('tipo'), Publication::TYPES) ? $request->query('tipo') : Publication::TYPE_POST,
                'caption' => mb_substr((string) $request->query('legenda', ''), 0, self::MAX_CAPTION) ?: null,
                'share_to_feed' => true,
            ]),
            'accounts' => $accounts,
            'lists' => MentionList::orderBy('name')->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Arquivos grandes chegam antes, em partes (uploads[]); os pequenos podem vir direto (files[]).
        if ($request->filled('uploads') && ! $request->files->has('files')) {
            try {
                $request->files->set('files', array_map(
                    fn ($id) => app(ChunkedUploads::class)->file((string) $id),
                    array_slice((array) $request->input('uploads'), 0, 10),
                ));
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['files' => $e->getMessage()]);
            }
        }

        $data = $request->validate([
            'instagram_account_id' => ['required', 'exists:instagram_accounts,id'],
            'type' => ['required', 'in:'.implode(',', array_keys(Publication::TYPES))],
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['file', 'mimetypes:'.implode(',', [...MediaStorage::IMAGE_MIMES, ...MediaStorage::VIDEO_MIMES]), 'max:307200'],
        ] + $this->commonRules(), [], $this->attributeNames());

        $type = $data['type'];
        $files = $request->file('files');
        $this->validateFilesForType($type, $files);
        $mentions = $this->mentions($request, $type);
        $collaborators = $this->collaborators($request, $type);
        $this->validateCaption($data['caption'] ?? null);
        $scheduledAt = $this->scheduledAt($request);
        $cover = $type === Publication::TYPE_REEL ? $request->file('cover') : null;

        $stored = [];
        try {
            $publication = DB::transaction(function () use ($data, $type, $files, $mentions, $collaborators, $cover, $scheduledAt, $request, &$stored) {
                $coverPath = null;
                if ($cover) {
                    [, $coverPath] = $this->storage->store($cover);
                    $stored[] = $coverPath;
                }

                $publication = Publication::create([
                    'instagram_account_id' => $data['instagram_account_id'],
                    'type' => $type,
                    'caption' => $type === Publication::TYPE_STORY ? null : ($data['caption'] ?? null),
                    'mentions' => $mentions,
                    'share_to_feed' => $request->boolean('share_to_feed', true),
                    'trial_graduation' => $this->trialGraduation($request, $type),
                    'cover_path' => $coverPath,
                    'collaborators' => $collaborators,
                    ...$this->location($request, $type),
                    'scheduled_at' => $scheduledAt,
                    'status' => Publication::STATUS_SCHEDULED,
                    'created_by' => $request->user()?->id,
                ]);

                foreach (array_values($files) as $i => $file) {
                    [$kind, $path] = $this->storage->store($file);
                    $stored[] = $path;
                    $publication->items()->create(['position' => $i, 'kind' => $kind, 'path' => $path]);
                }

                return $publication;
            });
        } catch (RuntimeException $e) {
            array_walk($stored, fn ($p) => $this->storage->delete($p));
            throw ValidationException::withMessages(['files' => $e->getMessage()]);
        }

        return $this->afterSave($publication->load('items', 'account'), 'Publicação agendada.');
    }

    /** Recebe uma parte de um arquivo grande (o navegador divide em pedaços de 2 MB). */
    public function uploadChunk(Request $request, ChunkedUploads $uploads): JsonResponse
    {
        $request->validate([
            'upload_id' => ['required', 'uuid'],
            'index' => ['required', 'integer', 'min:0'],
            'total' => ['required', 'integer', 'min:1'],
            'name' => ['required', 'string', 'max:255'],
            'chunk' => ['required', 'file'],
        ]);
        try {
            $done = $uploads->receive($request->input('upload_id'), (int) $request->input('index'), (int) $request->input('total'),
                $request->input('name'), $request->file('chunk'));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['upload' => $done, 'complete' => $done !== null]);
    }

    public function edit(Publication $publication): View|RedirectResponse
    {
        if (! $publication->isEditable()) {
            return redirect()->route('publications.index')->with('error', 'Essa publicação não pode mais ser alterada.');
        }

        return view('publishing::form', [
            'publication' => $publication->load('items'),
            'accounts' => InstagramAccount::orderBy('username')->get(),
            'lists' => MentionList::orderBy('name')->get(),
        ]);
    }

    public function update(Request $request, Publication $publication): RedirectResponse
    {
        if (! $publication->isEditable()) {
            return redirect()->route('publications.index')->with('error', 'Essa publicação não pode mais ser alterada.');
        }

        $data = $request->validate($this->commonRules(), [], $this->attributeNames());
        $this->validateCaption($data['caption'] ?? null);

        $type = $publication->type;
        $mentions = $this->mentions($request, $type);
        $collaborators = $this->collaborators($request, $type);
        $coverPath = $publication->cover_path;
        if ($type === Publication::TYPE_REEL && ($request->hasFile('cover') || $request->boolean('remove_cover'))) {
            if ($coverPath) {
                $this->storage->delete($coverPath);
            }
            $coverPath = null;
            if ($request->hasFile('cover')) {
                try {
                    [, $coverPath] = $this->storage->store($request->file('cover'));
                } catch (RuntimeException $e) {
                    throw ValidationException::withMessages(['cover' => $e->getMessage()]);
                }
            }
        }

        $publication->update([
            'caption' => $type === Publication::TYPE_STORY ? null : ($data['caption'] ?? null),
            'mentions' => $mentions,
            'collaborators' => $collaborators,
            'cover_path' => $coverPath,
            ...$this->location($request, $type),
            'share_to_feed' => $request->boolean('share_to_feed', true),
            'trial_graduation' => $this->trialGraduation($request, $type),
            'scheduled_at' => $this->scheduledAt($request),
            'status' => Publication::STATUS_SCHEDULED,
            'attempts' => 0,
            'error' => null,
            'container_id' => null,
        ]);
        $publication->items()->update(['container_id' => null]);
        \App\Support\System\Alerts::resolve('publicacao:'.$publication->id);

        return $this->afterSave($publication->load('items', 'account'), 'Publicação atualizada.');
    }

    public function cancel(Publication $publication): RedirectResponse
    {
        if ($publication->status !== Publication::STATUS_SCHEDULED) {
            return back()->with('error', 'Só dá para cancelar publicações que ainda não começaram a ser enviadas.');
        }
        $publication->update(['status' => Publication::STATUS_CANCELLED]);

        return redirect()->route('publications.index')->with('status', 'Publicação cancelada.');
    }

    public function retry(Publication $publication): RedirectResponse
    {
        if ($publication->status !== Publication::STATUS_FAILED) {
            return back();
        }
        $publication->update([
            'status' => Publication::STATUS_SCHEDULED,
            'scheduled_at' => now(),
            'attempts' => 0,
            'error' => null,
        ]);
        \App\Support\System\Alerts::resolve('publicacao:'.$publication->id);

        return $this->afterSave($publication->load('items', 'account'), 'Nova tentativa iniciada.');
    }

    public function destroy(Publication $publication): RedirectResponse
    {
        if (in_array($publication->status, [Publication::STATUS_PROCESSING, Publication::STATUS_PUBLISHED], true)) {
            return back()->with('error', 'Publicações enviadas ou em envio não podem ser apagadas daqui.');
        }
        foreach ($publication->items as $item) {
            $this->storage->delete($item->path);
        }
        if ($publication->cover_path) {
            $this->storage->delete($publication->cover_path);
        }
        \App\Support\System\Alerts::resolve('publicacao:'.$publication->id);
        $publication->delete();

        return redirect()->route('publications.index')->with('status', 'Publicação apagada.');
    }

    /** Se é para agora e só tem imagens, já tenta publicar; vídeos seguem pelo cron. */
    private function afterSave(Publication $publication, string $message): RedirectResponse
    {
        if (! $publication->scheduled_at->isFuture()) {
            if ($publication->hasVideo()) {
                return redirect()->route('publications.index')
                    ->with('status', 'Enviando o vídeo para a Meta. A publicação sai em alguns minutos.');
            }

            @set_time_limit(120);
            $this->publisher->advance($publication);
            $publication->refresh();

            return match ($publication->status) {
                Publication::STATUS_PUBLISHED => redirect()->route('publications.index')->with('status', 'Publicado no Instagram.'),
                Publication::STATUS_FAILED => redirect()->route('publications.index')->with('error', 'Não foi possível publicar: '.$publication->error),
                default => redirect()->route('publications.index')->with('status', 'A Meta está processando. A publicação sai em alguns minutos.'),
            };
        }

        $when = $publication->scheduled_at->timezone(config('app.timezone'))->format('d/m/Y \à\s H:i');

        return redirect()->route('publications.index')->with('status', "{$message} Sai em {$when}.");
    }

    private function commonRules(): array
    {
        return [
            'caption' => ['nullable', 'string', 'max:'.self::MAX_CAPTION],
            'mention_lists' => ['nullable', 'array'],
            'mention_lists.*' => ['integer', 'exists:mention_lists,id'],
            'mentions_text' => ['nullable', 'string', 'max:2000'],
            'collaborators_text' => ['nullable', 'string', 'max:200'],
            'cover' => ['nullable', 'file', 'mimetypes:'.implode(',', MediaStorage::IMAGE_MIMES), 'max:8192'],
            'remove_cover' => ['nullable', 'boolean'],
            'trial' => ['nullable', 'boolean'],
            'trial_graduation' => ['nullable', 'in:'.implode(',', array_keys(Publication::TRIAL_GRADUATIONS))],
            'location_id' => ['nullable', 'regex:/^\d{3,30}$/'],
            'location_name' => ['nullable', 'string', 'max:255'],
            'when' => ['required', 'in:now,schedule'],
            'scheduled_at' => ['nullable', 'required_if:when,schedule', 'date'],
        ];
    }

    private function attributeNames(): array
    {
        return [
            'instagram_account_id' => 'conta', 'type' => 'tipo', 'files' => 'arquivos', 'files.*' => 'arquivo',
            'caption' => 'legenda', 'mentions_text' => 'perfis', 'scheduled_at' => 'data e hora',
            'collaborators_text' => 'colaboradores', 'cover' => 'capa', 'location_id' => 'local',
        ];
    }

    /** @param  array<int, UploadedFile>  $files */
    private function validateFilesForType(string $type, array $files): void
    {
        $kinds = array_map(fn (UploadedFile $f) => in_array($f->getMimeType(), MediaStorage::VIDEO_MIMES, true) ? 'video' : 'image', $files);
        $count = count($files);

        $error = match ($type) {
            Publication::TYPE_POST => $count !== 1 || $kinds[0] !== 'image' ? 'Post precisa de exatamente 1 imagem. Para vídeo, use Reel.' : null,
            Publication::TYPE_CAROUSEL => $count < 2 || $count > 10 ? 'Carrossel precisa de 2 a 10 imagens ou vídeos.' : null,
            Publication::TYPE_REEL => $count !== 1 || $kinds[0] !== 'video' ? 'Reel precisa de exatamente 1 vídeo (MP4 ou MOV).' : null,
            Publication::TYPE_STORY => $count !== 1 ? 'Story precisa de exatamente 1 imagem ou vídeo.' : null,
            default => null,
        };
        if (! $error && $type === Publication::TYPE_STORY && $kinds[0] === 'video' && $files[0]->getSize() > ChunkedUploads::STORY_MAX_BYTES) {
            $error = 'Vídeo de story pode ter até 100 MB (limite da Meta). Comprima o vídeo e tente de novo.';
        }
        if ($error) {
            throw ValidationException::withMessages(['files' => $error]);
        }

        // No feed, o Instagram só aceita fotos entre 4:5 (retrato) e 1,91:1 (paisagem).
        if (in_array($type, [Publication::TYPE_POST, Publication::TYPE_CAROUSEL], true)) {
            foreach ($files as $i => $file) {
                if ($kinds[$i] !== 'image') {
                    continue;
                }
                $size = @getimagesize($file->getRealPath());
                if ($size && $size[1] > 0) {
                    $ratio = $size[0] / $size[1];
                    if ($ratio < 0.79 || $ratio > 1.92) {
                        throw ValidationException::withMessages(['files' => sprintf(
                            'A imagem "%s" tem proporção %dx%d. No feed o Instagram aceita de 4:5 (ex.: 1080x1350) até 1,91:1 (ex.: 1080x566).',
                            $file->getClientOriginalName(), $size[0], $size[1],
                        )]);
                    }
                }
            }
        }
    }

    /** @return list<string> */
    private function mentions(Request $request, string $type): array
    {
        $usernames = MentionList::parseUsernames($request->input('mentions_text'));
        foreach (MentionList::whereIn('id', (array) $request->input('mention_lists', []))->get() as $list) {
            array_push($usernames, ...$list->usernames);
        }
        $usernames = array_values(array_unique($usernames));

        if ($usernames === []) {
            return [];
        }
        if ($type === Publication::TYPE_REEL) {
            throw ValidationException::withMessages(['mentions_text' => 'A API do Instagram não permite marcar perfis em reels. Mencione na legenda com @.']);
        }
        $invalid = array_filter($usernames, fn ($u) => ! MentionList::isValidUsername($u));
        if ($invalid) {
            throw ValidationException::withMessages(['mentions_text' => 'Perfis inválidos: @'.implode(', @', $invalid)]);
        }
        if (count($usernames) > Publication::MAX_MENTIONS) {
            throw ValidationException::withMessages(['mentions_text' => sprintf(
                'São %d perfis. O Instagram aceita no máximo %d marcações por publicação.', count($usernames), Publication::MAX_MENTIONS,
            )]);
        }

        return $usernames;
    }

    private function trialGraduation(Request $request, string $type): ?string
    {
        if ($type !== Publication::TYPE_REEL || ! $request->boolean('trial')) {
            return null;
        }

        return $request->input('trial_graduation') ?: 'MANUAL';
    }

    /** @return list<string> */
    private function collaborators(Request $request, string $type): array
    {
        $usernames = array_values(array_unique(MentionList::parseUsernames($request->input('collaborators_text'))));
        if ($usernames === [] || ! in_array($type, Publication::COLLAB_TYPES, true)) {
            return [];
        }
        $invalid = array_filter($usernames, fn ($u) => ! MentionList::isValidUsername($u));
        if ($invalid) {
            throw ValidationException::withMessages(['collaborators_text' => 'Perfis inválidos: @'.implode(', @', $invalid)]);
        }
        if (count($usernames) > Publication::MAX_COLLABORATORS) {
            throw ValidationException::withMessages(['collaborators_text' => 'O Instagram aceita no máximo 3 colaboradores por publicação.']);
        }

        return $usernames;
    }

    /** @return array{location_id: ?string, location_name: ?string} */
    private function location(Request $request, string $type): array
    {
        $id = $request->input('location_id');
        if (! filled($id) || ! in_array($type, Publication::COLLAB_TYPES, true)) {
            return ['location_id' => null, 'location_name' => null];
        }

        return ['location_id' => (string) $id, 'location_name' => $request->input('location_name') ?: null];
    }

    /**
     * Busca locais (Páginas do Facebook com endereço) para marcar na publicação.
     * Aceita um nome, o ID da página ou o link dela no Facebook.
     */
    public function locations(Request $request, GraphClient $graph): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        $account = InstagramAccount::active()->first();
        if (mb_strlen($q) < 2 || ! $account) {
            return response()->json(['results' => []]);
        }

        $fields = 'id,name,location{street,city,state}';
        try {
            $ref = $this->pageReference($q);
            if ($ref !== null) {
                $page = $graph->get($ref, ['fields' => $fields], $account->access_token);
                $rows = [$page];
            } else {
                $rows = $graph->get('pages/search', ['q' => $q, 'fields' => $fields, 'limit' => 10], $account->access_token)['data'] ?? [];
            }
        } catch (MetaApiException $e) {
            return response()->json([
                'results' => [],
                'error' => 'A Meta não permitiu buscar locais por nome nesta conta. Cole o link da página do local no Facebook (ex.: facebook.com/nomedolocal).',
                'detail' => $e->getMessage(),
            ]);
        }

        $results = [];
        foreach ($rows as $row) {
            $loc = $row['location'] ?? null;
            if (! $loc || empty($row['id'])) {
                continue; // a Meta só aceita páginas que têm endereço
            }
            $results[] = [
                'id' => (string) $row['id'],
                'name' => $row['name'] ?? $row['id'],
                'address' => implode(', ', array_filter([$loc['street'] ?? null, $loc['city'] ?? null, $loc['state'] ?? null])),
            ];
        }

        return response()->json(['results' => $results, 'error' => $results === [] && $rows !== [] ? 'Essa página não tem endereço cadastrado, então não serve como local.' : null]);
    }

    /** Converte um ID ou link do Facebook no identificador da página; null se for um nome para buscar. */
    private function pageReference(string $q): ?string
    {
        if (preg_match('/^\d{5,30}$/', $q)) {
            return $q;
        }
        if (! preg_match('~facebook\.com/~i', $q)) {
            return null;
        }
        $url = parse_url(str_starts_with($q, 'http') ? $q : 'https://'.$q);
        parse_str($url['query'] ?? '', $query);
        if (! empty($query['id']) && ctype_digit((string) $query['id'])) {
            return (string) $query['id'];
        }
        $segments = array_values(array_filter(explode('/', $url['path'] ?? '')));
        if (($segments[0] ?? '') === 'pages') {
            return end($segments) ?: null; // facebook.com/pages/Nome/123
        }

        return isset($segments[0]) && preg_match('/^[A-Za-z0-9.\-]+$/', $segments[0]) ? $segments[0] : null;
    }

    private function validateCaption(?string $caption): void
    {
        if ($caption && preg_match_all('/#[\p{L}\p{N}_]+/u', $caption) > self::MAX_HASHTAGS) {
            throw ValidationException::withMessages(['caption' => 'O Instagram aceita no máximo 30 hashtags por legenda.']);
        }
        if ($caption && preg_match_all('/@[A-Za-z0-9._]+/', $caption) > Publication::MAX_MENTIONS) {
            throw ValidationException::withMessages(['caption' => 'O Instagram aceita no máximo 20 menções (@) por legenda.']);
        }
    }

    private function scheduledAt(Request $request): Carbon
    {
        if ($request->input('when') !== 'schedule') {
            return now();
        }

        $at = Carbon::parse($request->input('scheduled_at'), config('app.timezone'));
        if ($at->lt(now()->subMinute())) {
            throw ValidationException::withMessages(['scheduled_at' => 'Escolha uma data e hora no futuro.']);
        }

        return $at;
    }
}
