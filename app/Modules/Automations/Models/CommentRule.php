<?php

namespace App\Modules\Automations\Models;

use App\Modules\Automations\Services\Text;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CommentRule extends Model
{
    protected $guarded = ['id', 'uses'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'hide' => 'boolean', 'keywords' => 'array', 'replies' => 'array'];
    }

    public function scopeOrdered(Builder $query): Builder
    {
        return $query->orderBy('position')->orderBy('id');
    }

    public function matches(string $text): bool
    {
        return Text::containsAny($text, $this->keywords ?? []);
    }

    public function isCatchAll(): bool
    {
        return empty($this->keywords);
    }

    /** Sorteia uma das variações, evitando repetir a última usada. */
    public function pickReply(string $username, ?string $last = null): ?string
    {
        $options = array_values(array_filter($this->replies ?? [], fn ($r) => trim((string) $r) !== ''));
        if (! $options) {
            return null;
        }
        $fresh = array_values(array_filter($options, fn ($r) => Text::fill($r, $username) !== $last));
        $pool = $fresh ?: $options;

        return Text::fill($pool[array_rand($pool)], $username);
    }
}
