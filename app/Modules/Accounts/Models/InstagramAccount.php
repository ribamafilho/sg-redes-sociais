<?php

namespace App\Modules\Accounts\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class InstagramAccount extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_NEEDS_RECONNECT = 'needs_reconnect';

    /** Desconectada por você: nada roda, mas agendamentos e histórico ficam guardados. */
    public const STATUS_DISCONNECTED = 'disconnected';

    protected $fillable = [
        'ig_user_id', 'username', 'name', 'profile_picture_url', 'followers_count', 'media_count',
        'page_id', 'page_name', 'access_token', 'token_expires_at', 'status', 'last_error',
        'last_synced_at', 'connected_by',
    ];

    protected $hidden = ['access_token'];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'last_synced_at' => 'datetime',
        ];
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', self::STATUS_ACTIVE);
    }

    public function markNeedsReconnect(string $error): void
    {
        if ($this->status === self::STATUS_DISCONNECTED) {
            return;
        }
        $wasActive = $this->status === self::STATUS_ACTIVE;
        $this->update(['status' => self::STATUS_NEEDS_RECONNECT, 'last_error' => $error]);
        if ($wasActive) {
            \App\Support\System\Alerts::raise('conta:'.$this->id, 'Conta precisa ser reconectada',
                "A Meta recusou o acesso de @{$this->username}. Publicações e automações estão paradas até reconectar em Contas.",
                \App\Support\System\Alerts::CRITICAL);
            \App\Support\System\Activity::log('contas', 'desconectada', "@{$this->username} perdeu a conexão com a Meta", ['erro' => $error]);
        }
    }
}
