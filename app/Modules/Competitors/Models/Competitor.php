<?php

namespace App\Modules\Competitors\Models;

use App\Modules\Accounts\Models\InstagramAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Competitor extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_NOT_FOUND = 'not_found';

    public const STATUS_ERROR = 'error';

    /** Teto de perfis acompanhados, para não pesar no limite de uso da Meta. */
    public const MAX = 20;

    protected $fillable = [
        'username', 'instagram_account_id', 'ig_id', 'name', 'biography', 'profile_picture_url', 'website',
        'followers_count', 'follows_count', 'media_count', 'status', 'last_error', 'last_synced_at',
    ];

    protected function casts(): array
    {
        return ['last_synced_at' => 'datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(InstagramAccount::class, 'instagram_account_id');
    }

    public function snapshots(): HasMany
    {
        return $this->hasMany(CompetitorSnapshot::class)->orderBy('date');
    }

    public function media(): HasMany
    {
        return $this->hasMany(CompetitorMedia::class)->orderByDesc('posted_at');
    }

    public function isOwn(): bool
    {
        return $this->instagram_account_id !== null;
    }

    public function scopeRivals($query)
    {
        return $query->whereNull('instagram_account_id');
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'Atualizado',
            self::STATUS_NOT_FOUND => 'Não encontrado',
            self::STATUS_ERROR => 'Erro',
            default => 'Aguardando coleta',
        };
    }
}
