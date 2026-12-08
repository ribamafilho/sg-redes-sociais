<?php

namespace App\Modules\Automations\Services;

use App\Modules\Accounts\Models\InstagramAccount;
use App\Modules\Automations\Models\AutomationSetting;
use App\Modules\Automations\Models\CommentAction;
use App\Modules\Automations\Models\DmAction;
use App\Modules\Automations\Models\DmConversation;
use App\Modules\Automations\Models\DmFlow;
use App\Support\Meta\GraphClient;
use App\Support\Meta\MetaApiException;
use App\Support\Meta\MetaUsage;
use App\Support\System\Activity;
use App\Support\System\Alerts;
use Illuminate\Support\Carbon;

/**
 * Fluxos de mensagens no Direct, por consulta periódica das conversas:
 * uma palavra-chave inicia o fluxo; os botões de resposta rápida levam às próximas etapas.
 * Só age quando a última mensagem da conversa é da pessoa: se alguém da equipe respondeu, a automação fica quieta.
 */
class DmAutomation
{
    public function __construct(private readonly GraphClient $graph) {}

    public function poll(InstagramAccount $account, AutomationSetting $settings): int
    {
        if (! $settings->dm_enabled_at) {
            return 0;
        }
        $conversations = $this->graph->get("{$account->page_id}/conversations", [
            'platform' => 'instagram',
            'fields' => 'id,updated_time,messages.limit(3){id,from,message,created_time}',
            'limit' => 20,
        ], $account->access_token)['data'] ?? [];

        $flows = DmFlow::where('active', true)->orderBy('id')->get();
        $queued = 0;
        foreach ($conversations as $conversation) {
            $latest = $conversation['messages']['data'][0] ?? null;
            if (! $latest || empty($latest['from']['id'])) {
                continue;
            }
            $from = $latest['from'];
            if ($from['id'] === $account->ig_user_id || strcasecmp($from['username'] ?? '', $account->username) === 0) {
                continue;
            }
            $at = Carbon::parse($latest['created_time'])->setTimezone(config('app.timezone'));
            if ($at->lt($settings->dm_enabled_at)) {
                continue;
            }
            $queued += (int) $this->consider($account, $settings, $flows, $from, $latest, $at);
        }

        return $queued;
    }

    private function consider(InstagramAccount $account, AutomationSetting $settings, $flows, array $from, array $message, Carbon $at): bool
    {
        $conversation = DmConversation::firstOrCreate(
            ['instagram_account_id' => $account->id, 'igsid' => $from['id']],
            ['username' => $from['username'] ?? null],
        );
        if ($conversation->last_handled_message_id === $message['id']) {
            return false;
        }
        $conversation->update([
            'last_user_message_at' => $at,
            'last_handled_message_id' => $message['id'],
            'username' => $from['username'] ?? $conversation->username,
        ]);
        if (DmAction::where('dm_conversation_id', $conversation->id)->where('status', CommentAction::PENDING)->exists()) {
            return false;
        }

        $text = (string) ($message['message'] ?? '');
        [$flow, $step] = [null, null];

        $current = $conversation->flow;
        if ($current && $current->active && $conversation->step) {
            $next = $current->nextFor($conversation->step, $text);
            if ($next === 0) {
                $conversation->update(['dm_flow_id' => null, 'step' => null]);

                return false;
            }
            if ($next !== null) {
                [$flow, $step] = [$current, $next];
            }
        }
        if (! $flow) {
            $flow = $flows->first(fn (DmFlow $f) => $f->matches($text));
            $step = $flow ? 1 : null;
        }
        if (! $flow || ! $flow->step($step)) {
            return false;
        }

        $min = $settings->dm_min_seconds;
        DmAction::firstOrCreate(['trigger_message_id' => $message['id']], [
            'dm_conversation_id' => $conversation->id,
            'dm_flow_id' => $flow->id,
            'step' => $step,
            'incoming_text' => mb_substr($text, 0, 1000),
            'status' => CommentAction::PENDING,
            'due_at' => $settings->afterQuiet(now()->addSeconds(random_int($min, max($min, $settings->dm_max_seconds)))),
        ]);

        return true;
    }

    public function execute(AutomationSetting $settings, int $max = 5): int
    {
        if (! MetaUsage::automationAllowed() || $settings->isQuiet(now())) {
            return 0;
        }
        $sent = 0;
        $actions = DmAction::with('conversation', 'flow')->where('status', CommentAction::PENDING)
            ->where('due_at', '<=', now())->orderBy('due_at')->limit($max)->get();
        foreach ($actions as $action) {
            $conversation = $action->conversation;
            $step = $action->flow?->step($action->step);
            if (! $step || ! $action->flow->active) {
                $action->update(['status' => CommentAction::SKIPPED, 'error' => 'O fluxo foi desativado ou alterado.']);

                continue;
            }
            if (! $conversation->insideWindow()) {
                $action->update(['status' => CommentAction::SKIPPED, 'error' => 'Passou da janela de 24h da Meta.']);

                continue;
            }
            $account = InstagramAccount::find($conversation->instagram_account_id);
            if (! $account || $account->status !== InstagramAccount::STATUS_ACTIVE) {
                continue;
            }
            try {
                $this->send($action, $conversation, $step, $account);
                $sent++;
            } catch (MetaApiException $e) {
                $stop = Guard::handle($e, $account, 'dm');
                if (! $e->isRateLimit() && ! $e->isAuthError()) {
                    $action->update(['status' => CommentAction::FAILED, 'error' => $e->getMessage()]);
                }
                if ($stop) {
                    break;
                }
            }
        }

        return $sent;
    }

    private function send(DmAction $action, DmConversation $conversation, array $step, InstagramAccount $account): void
    {
        $message = ['text' => Text::fill($step['text'], $conversation->username ?? '')];
        $options = array_values(array_filter($step['options'] ?? [], fn ($o) => trim($o['label'] ?? '') !== ''));
        if ($options) {
            $message['quick_replies'] = array_map(fn ($o) => [
                'content_type' => 'text',
                'title' => mb_substr($o['label'], 0, DmFlow::LABEL_MAX),
                'payload' => "fluxo:{$action->dm_flow_id}:{$o['next']}",
            ], $options);
        }

        $this->graph->post("{$account->page_id}/messages", [
            'recipient' => json_encode(['id' => $conversation->igsid]),
            'message' => json_encode($message, JSON_UNESCAPED_UNICODE),
            'messaging_type' => 'RESPONSE',
        ], $account->access_token);

        $action->update(['status' => CommentAction::DONE, 'done_at' => now(), 'error' => null]);
        $conversation->update($options
            ? ['dm_flow_id' => $action->dm_flow_id, 'step' => $action->step]
            : ['dm_flow_id' => null, 'step' => null]);
        if ($action->step === 1) {
            $action->flow->increment('uses');
        }
        Alerts::resolve('automacoes:permissao-dm');
        Activity::log('automacoes', 'dm', "Fluxo \"{$action->flow->name}\" (etapa {$action->step}) enviado para @{$conversation->username}", [
            'recebida' => $action->incoming_text,
        ]);
    }
}
