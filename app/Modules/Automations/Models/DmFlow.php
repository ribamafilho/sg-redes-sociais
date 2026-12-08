<?php

namespace App\Modules\Automations\Models;

use App\Modules\Automations\Services\Text;
use Illuminate\Database\Eloquent\Model;

/**
 * Fluxo de mensagens: etapas com texto e botões de resposta rápida.
 * steps = [['text' => '...', 'options' => [['label' => 'Quero cotação', 'next' => 2], ...]], ...]
 * "next" é o número da etapa (1, 2, 3...) ou 0 para encerrar.
 */
class DmFlow extends Model
{
    public const MAX_STEPS = 8;

    public const MAX_OPTIONS = 3;

    public const LABEL_MAX = 20;

    protected $guarded = ['id', 'uses'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'keywords' => 'array', 'steps' => 'array'];
    }

    public function step(int $number): ?array
    {
        return $this->steps[$number - 1] ?? null;
    }

    public function matches(string $text): bool
    {
        return ! empty($this->keywords) && Text::containsAny($text, $this->keywords);
    }

    /** Qual etapa vem depois da resposta da pessoa na etapa $number (null = não reconheceu). */
    public function nextFor(int $number, string $answer): ?int
    {
        $answer = Text::normalize($answer);
        foreach ($this->step($number)['options'] ?? [] as $option) {
            if ($answer !== '' && Text::normalize($option['label']) === $answer) {
                return (int) $option['next'];
            }
        }

        return null;
    }
}
