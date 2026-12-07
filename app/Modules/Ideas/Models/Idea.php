<?php

namespace App\Modules\Ideas\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Idea extends Model
{
    public const FORMATS = ['reel' => 'Reel', 'carrossel' => 'Carrossel', 'story' => 'Story', 'post' => 'Post'];

    public const STATUSES = [
        'new' => 'Nova',
        'approved' => 'Vou gravar',
        'done' => 'Gravada',
        'discarded' => 'Descartada',
    ];

    protected $fillable = [
        'idea_batch_id', 'title', 'format', 'hook', 'script', 'caption', 'hashtags', 'cta', 'why', 'inspirations', 'status',
    ];

    protected function casts(): array
    {
        return ['script' => 'array', 'inspirations' => 'array'];
    }

    public function batch(): BelongsTo
    {
        return $this->belongsTo(IdeaBatch::class, 'idea_batch_id');
    }

    public function formatLabel(): string
    {
        return self::FORMATS[$this->format] ?? ucfirst($this->format);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /** Legenda pronta para levar ao agendamento. */
    public function fullCaption(): string
    {
        return trim(($this->caption ?? '')."\n\n".($this->hashtags ?? ''));
    }
}
