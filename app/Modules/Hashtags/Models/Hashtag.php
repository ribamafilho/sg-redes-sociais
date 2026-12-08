<?php

namespace App\Modules\Hashtags\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Hashtag extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_ERROR = 'error';

    /** A Meta ainda não aprovou o recurso de busca por hashtag para o app. */
    public const STATUS_BLOCKED = 'blocked';

    /** Limite da Meta: hashtags diferentes consultadas em 7 dias. */
    public const WEEKLY_LIMIT = 30;

    /** Quantas acompanhar de forma contínua (deixa folga para testar outras). */
    public const MAX_TRACKED = 25;

    protected $fillable = ['name', 'ig_hashtag_id', 'status', 'last_error', 'last_synced_at'];

    protected function casts(): array
    {
        return ['last_synced_at' => 'datetime'];
    }

    public function media(): HasMany
    {
        return $this->hasMany(HashtagMedia::class);
    }

    /** Normaliza "#Proteção Veicular" para "proteçãoveicular". */
    public static function normalize(string $raw): string
    {
        return mb_strtolower(preg_replace('/[\s#]+/u', '', $raw));
    }

    /** @return list<string> */
    public static function parse(?string $text): array
    {
        $parts = preg_split('/[\s,;]+/u', (string) $text, -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_filter(array_map([self::class, 'normalize'], $parts))));
    }

    public static function isValid(string $name): bool
    {
        return (bool) preg_match('/^[\p{L}\p{N}_]{2,100}$/u', $name);
    }

    /** Hashtags diferentes consultadas nos últimos 7 dias. */
    public static function usedThisWeek(): array
    {
        return HashtagQuery::where('queried_at', '>=', now()->subDays(7))->distinct()->pluck('name')->all();
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_ACTIVE => 'Atualizada',
            self::STATUS_ERROR => 'Erro',
            self::STATUS_BLOCKED => 'Aguardando a Meta',
            default => 'Aguardando coleta',
        };
    }
}
