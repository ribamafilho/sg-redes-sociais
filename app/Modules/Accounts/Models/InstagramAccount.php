<?php

namespace App\Modules\Accounts\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class InstagramAccount extends Model
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_NEEDS_RECONNECT = 'needs_reconnect';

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
        $this->update(['status' => self::STATUS_NEEDS_RECONNECT, 'last_error' => $error]);
    }
}
