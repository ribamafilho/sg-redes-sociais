<?php

namespace App\Modules\Automations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DmConversation extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['last_user_message_at' => 'datetime'];
    }

    public function flow(): BelongsTo
    {
        return $this->belongsTo(DmFlow::class, 'dm_flow_id');
    }

    /** A Meta só deixa a empresa responder até 24h depois da última mensagem da pessoa. */
    public function insideWindow(): bool
    {
        return $this->last_user_message_at && $this->last_user_message_at->gt(now()->subHours(24)->addMinutes(10));
    }
}
