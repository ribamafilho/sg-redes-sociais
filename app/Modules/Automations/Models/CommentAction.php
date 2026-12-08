<?php

namespace App\Modules\Automations\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Um comentário visto pela automação e o que foi (ou será) feito com ele. */
class CommentAction extends Model
{
    public const PENDING = 'pending';

    public const DONE = 'done';

    public const IGNORED = 'ignored';

    public const SKIPPED = 'skipped';

    public const FAILED = 'failed';

    public const STATUSES = [
        self::PENDING => 'Na fila',
        self::DONE => 'Respondido',
        self::IGNORED => 'Sem regra',
        self::SKIPPED => 'Pulado',
        self::FAILED => 'Falhou',
    ];

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['hide' => 'boolean', 'commented_at' => 'datetime', 'due_at' => 'datetime', 'done_at' => 'datetime'];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(CommentRule::class, 'comment_rule_id');
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function badgeClass(): string
    {
        return match ($this->status) {
            self::DONE => 'ok',
            self::PENDING => 'warn',
            self::FAILED => 'danger',
            default => 'muted-badge',
        };
    }
}
