<?php

namespace App\Modules\Ideas\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IdeaBatch extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_DONE = 'done';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'status', 'focus', 'count', 'automatic', 'error', 'model', 'input_tokens', 'output_tokens',
        'attempts', 'started_at', 'finished_at', 'created_by',
    ];

    protected function casts(): array
    {
        return ['automatic' => 'boolean', 'started_at' => 'datetime', 'finished_at' => 'datetime'];
    }

    public function ideas(): HasMany
    {
        return $this->hasMany(Idea::class);
    }

    public function isRunning(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING, self::STATUS_PROCESSING], true);
    }
}
