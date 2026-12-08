<?php

namespace App\Modules\Automations\Services;

use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Automations\Models\AutomationSetting;
use App\Modules\Automations\Models\CommentAction;
use App\Modules\Automations\Models\CommentRule;
use App\Support\Meta\GraphClient;
use App\Support\Meta\MetaApiException;
use App\Support\Meta\MetaUsage;
use App\Support\System\Activity;
use App\Support\System\Alerts;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Respostas automáticas em comentários, por consulta periódica (sem webhook):
 *   1. lê os comentários novos dos posts recentes e decide qual regra vale;
 *   2. agenda a resposta com atraso aleatório, espaçada das outras e fora do horário de silêncio;
 *   3. na hora marcada, confere de novo se ainda faz sentido e responde.
 */
class CommentAutomation
{
    public function __construct(private readonly GraphClient $graph) {}

    public function poll(InstagramAccount $account, AutomationSetting $settings): int
    {
        if (! $settings->comments_enabled_at) {
            return 0;
        }
        $media = $this->graph->get("{$account->ig_user_id}/media", [
            'fields' => 'id,timestamp,comments_count,permalink', 'limit' => 25,
        ], $account->access_token)['data'] ?? [];

        $rules = $this->rules();
        $queued = 0;
        foreach ($media as $item) {
            if (Carbon::parse($item['timestamp'])->lt(now()->subDays($settings->lookback_days))) {
                continue;
            }
            $count = (int) ($item['comments_count'] ?? 0);
            $key = "automacoes:comentarios:{$item['id']}";
            if ($count === 0 || Cache::get($key) === $count) {
                continue;
            }
            $comments = $this->graph->get("{$item['id']}/comments", [
                'fields' => 'id,text,timestamp,username,from{id,username},replies.limit(20){username}', 'limit' => 50,
            ], $account->access_token)['data'] ?? [];
            foreach ($comments as $comment) {
                $queued += (int) $this->consider($account, $settings, $rules, $item, $comment);
            }
            Cache::forever($key, $count);
        }

        return $queued;
    }

    /** Regras com palavra-chave primeiro (na ordem definida); as de "qualquer comentário" por último. */
    private function rules()
    {
        return CommentRule::where('active', true)->ordered()->get()->sortBy(fn (CommentRule $r) => $r->isCatchAll() ? 1 : 0)->values();
    }

    private function consider(InstagramAccount $account, AutomationSetting $settings, $rules, array $media, array $comment): bool
    {
        if (CommentAction::where('comment_id', $comment['id'])->exists()) {
            return false;
        }
        $at = Carbon::parse($comment['timestamp'])->setTimezone(config('app.timezone'));
        $username = $comment['username'] ?? $comment['from']['username'] ?? '';
        if ($at->lt($settings->comments_enabled_at) || strcasecmp($username, $account->username) === 0) {
            return false;
        }

        $base = [
            'instagram_account_id' => $account->id,
            'comment_id' => $comment['id'],
            'media_id' => $media['id'],
            'media_permalink' => $media['permalink'] ?? null,
            'username' => $username,
            'text' => $comment['text'] ?? '',
            'commented_at' => $at,
        ];

        if ($this->repliedByAccount($comment, $account)) {
            CommentAction::create($base + ['status' => CommentAction::SKIPPED, 'error' => 'Você já tinha respondido.']);

            return false;
        }

        $rule = $rules->first(fn (CommentRule $r) => $r->isCatchAll() || $r->matches($comment['text'] ?? ''));
        if (! $rule) {
            CommentAction::create($base + ['status' => CommentAction::IGNORED]);

            return false;
        }

        if ($settings->once_per_user && CommentAction::where('media_id', $media['id'])->where('username', $username)
            ->whereNotNull('comment_rule_id')->whereIn('status', [CommentAction::PENDING, CommentAction::DONE])->exists()) {
            CommentAction::create($base + ['comment_rule_id' => $rule->id, 'status' => CommentAction::SKIPPED, 'error' => 'Essa pessoa já recebeu resposta neste post.']);

            return false;
        }

        $last = CommentAction::where('comment_rule_id', $rule->id)->whereNotNull('reply_text')->latest('id')->value('reply_text');
        CommentAction::create($base + [
            'comment_rule_id' => $rule->id,
            'status' => CommentAction::PENDING,
            'reply_text' => $rule->pickReply($username, $last),
            'private_text' => $rule->private_reply ? Text::fill($rule->private_reply, $username) : null,
            'hide' => $rule->hide,
            'due_at' => $this->dueAt($settings, $at),
        ]);

        return true;
    }

    /** Atraso aleatório, nunca duas respostas coladas, e nada no horário de silêncio. */
    private function dueAt(AutomationSetting $settings, CarbonInterface $commentedAt): CarbonInterface
    {
        $min = $settings->reply_min_minutes * 60;
        $max = max($min, $settings->reply_max_minutes * 60);
        $due = ($commentedAt->gt(now()) ? $commentedAt : now())->copy()->addSeconds(random_int($min, $max));

        $lastDue = CommentAction::where('status', CommentAction::PENDING)->max('due_at');
        if ($lastDue && Carbon::parse($lastDue)->gt($due->copy()->subSeconds(90))) {
            $due = Carbon::parse($lastDue)->addSeconds(random_int(90, 420));
        }

        return $settings->afterQuiet($due);
    }

    private function repliedByAccount(array $comment, InstagramAccount $account): bool
    {
        foreach ($comment['replies']['data'] ?? [] as $reply) {
            if (strcasecmp($reply['username'] ?? '', $account->username) === 0) {
                return true;
            }
        }

        return false;
    }

    /** Envia as respostas que já chegaram na hora, respeitando limites. */
    public function execute(AutomationSetting $settings, int $max = 3): int
    {
        if (! MetaUsage::automationAllowed() || $settings->isQuiet(now())) {
            return 0;
        }

        CommentAction::where('status', CommentAction::PENDING)->where('due_at', '<', now()->subHours(48))
            ->update(['status' => CommentAction::SKIPPED, 'error' => 'Passou do prazo (48h) sem conseguir responder.']);

        $sent = 0;
        $actions = CommentAction::where('status', CommentAction::PENDING)->where('due_at', '<=', now())->orderBy('due_at')->limit($max)->get();
        foreach ($actions as $action) {
            if (! $this->withinLimits($settings)) {
                break;
            }
            $account = InstagramAccount::find($action->instagram_account_id);
            if (! $account || $account->status !== InstagramAccount::STATUS_ACTIVE) {
                continue;
            }
            try {
                if ($this->send($action, $account)) {
                    $sent++;
                }
            } catch (MetaApiException $e) {
                if (Guard::handle($e, $account, 'comentarios')) {
                    if (Guard::isPermissionError($e)) {
                        $action->update(['status' => CommentAction::FAILED, 'error' => $e->getMessage()]);
                    }
                    break;
                }
                $action->update(['status' => CommentAction::FAILED, 'error' => $e->getMessage()]);
                Activity::log('automacoes', 'falhou', "Não respondeu o comentário de @{$action->username}: {$e->getMessage()}");
            }
        }

        return $sent;
    }

    private function withinLimits(AutomationSetting $settings): bool
    {
        $done = fn (int $minutes) => CommentAction::where('status', CommentAction::DONE)->whereNotNull('reply_text')
            ->where('done_at', '>=', now()->subMinutes($minutes))->count();

        return $done(60) < $settings->hourly_limit && $done(24 * 60) < $settings->daily_limit;
    }

    private function send(CommentAction $action, InstagramAccount $account): bool
    {
        $token = $account->access_token;
        try {
            $current = $this->graph->get($action->comment_id, ['fields' => 'id,replies.limit(20){username}'], $token);
        } catch (MetaApiException $e) {
            if ($e->metaCode === 100) {
                $action->update(['status' => CommentAction::SKIPPED, 'error' => 'O comentário foi apagado.']);

                return false;
            }
            throw $e;
        }
        if ($this->repliedByAccount($current, $account)) {
            $action->update(['status' => CommentAction::SKIPPED, 'error' => 'Você respondeu antes da automação.']);

            return false;
        }

        if ($action->reply_text) {
            $this->graph->post("{$action->comment_id}/replies", ['message' => $action->reply_text], $token);
        }
        if ($action->hide) {
            $this->graph->post($action->comment_id, ['hide' => 'true'], $token);
        }
        $note = null;
        if ($action->private_text) {
            try {
                $this->graph->post("{$account->page_id}/messages", [
                    'recipient' => json_encode(['comment_id' => $action->comment_id]),
                    'message' => json_encode(['text' => $action->private_text], JSON_UNESCAPED_UNICODE),
                ], $token);
            } catch (MetaApiException $e) {
                $note = 'A mensagem no Direct não foi enviada: '.$e->getMessage();
                if (Guard::isPermissionError($e)) {
                    Guard::handle($e, $account, 'dm');
                }
            }
        }

        $action->update(['status' => CommentAction::DONE, 'done_at' => now(), 'error' => $note]);
        $action->rule?->increment('uses');
        Alerts::resolve('automacoes:permissao-comentarios');
        $what = collect([$action->reply_text ? 'respondeu' : null, $action->hide ? 'ocultou' : null, $action->private_text && ! $note ? 'mandou Direct para' : null])->filter()->join(', ');
        Activity::log('automacoes', 'comentario', ucfirst($what)." o comentário de @{$action->username}", [
            'comentario' => $action->text, 'resposta' => $action->reply_text, 'regra' => $action->rule?->name,
        ]);

        return true;
    }
}
