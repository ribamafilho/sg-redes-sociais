<?php

namespace App\Modules\Publishing\Models;

use Illuminate\Database\Eloquent\Model;

class MentionList extends Model
{
    protected $fillable = ['name', 'usernames'];

    protected function casts(): array
    {
        return ['usernames' => 'array'];
    }

    /**
     * Normaliza uma lista digitada ("@fulano, ciclano\nbeltrano") em usernames únicos, sem "@".
     *
     * @return list<string>
     */
    public static function parseUsernames(?string $text): array
    {
        $parts = preg_split('/[\s,;]+/', (string) $text, -1, PREG_SPLIT_NO_EMPTY);

        return array_values(array_unique(array_map(
            fn ($u) => strtolower(ltrim(trim($u), '@')),
            $parts,
        )));
    }

    public static function isValidUsername(string $username): bool
    {
        return (bool) preg_match('/^[a-z0-9._]{1,30}$/', $username);
    }
}
