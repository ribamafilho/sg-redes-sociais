<?php

namespace App\Modules\Automations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DmAction extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'done_at' => 'datetime'];
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(DmConversation::class, 'dm_conversation_id');
    }

    public function flow(): BelongsTo
    {
        return $this->belongsTo(DmFlow::class, 'dm_flow_id');
    }

    public function statusLabel(): string
    {
        return [CommentAction::PENDING => 'Na fila', CommentAction::DONE => 'Enviada', CommentAction::SKIPPED => 'Pulada', CommentAction::FAILED => 'Falhou'][$this->status] ?? $this->status;
    }

    public function badgeClass(): string
    {
        return (new CommentAction(['status' => $this->status]))->badgeClass();
    }
}
