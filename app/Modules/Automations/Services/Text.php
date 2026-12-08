<?php

namespace App\Modules\Automations\Services;

use Illuminate\Support\Str;

final class Text
{
    public static function normalize(string $text): string
    {
        return trim(preg_replace('/\s+/', ' ', Str::lower(Str::ascii($text))));
    }

    /** Palavras-chave separadas por vírgula ou linha → lista limpa. */
    public static function keywords(?string $raw): array
    {
        return collect(preg_split('/[,\n]+/', (string) $raw))
            ->map(fn ($k) => trim($k))->filter()->unique(fn ($k) => self::normalize($k))->take(30)->values()->all();
    }

    public static function lines(?string $raw): array
    {
        return collect(preg_split('/\R/', (string) $raw))->map(fn ($l) => trim($l))->filter()->take(15)->values()->all();
    }

    /** Verdadeiro se o texto tem alguma das palavras/expressões (ignora acento e maiúscula; palavra inteira). */
    public static function containsAny(string $text, array $keywords): bool
    {
        $haystack = ' '.preg_replace('/[^a-z0-9]+/', ' ', self::normalize($text)).' ';
        foreach ($keywords as $keyword) {
            $needle = trim(preg_replace('/[^a-z0-9]+/', ' ', self::normalize((string) $keyword)));
            if ($needle !== '' && str_contains($haystack, ' '.$needle.' ')) {
                return true;
            }
        }

        return false;
    }

    public static function fill(string $template, string $username): string
    {
        return trim(str_ireplace('{nome}', $username, $template));
    }
}
