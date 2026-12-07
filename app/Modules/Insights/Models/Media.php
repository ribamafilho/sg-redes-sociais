<?php

namespace App\Modules\Insights\Models;

use App\Modules\Accounts\Models\InstagramAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Media extends Model
{
    protected $table = 'ig_media';

    protected $fillable = [
        'instagram_account_id', 'ig_media_id', 'media_type', 'media_product_type', 'caption', 'permalink',
        'thumbnail_url', 'media_url', 'posted_at', 'like_count', 'comments_count', 'insights_synced_at',
    ];

    protected function casts(): array
    {
        return ['posted_at' => 'datetime', 'insights_synced_at' => 'datetime'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(InstagramAccount::class, 'instagram_account_id');
    }

    public function metrics(): HasMany
    {
        return $this->hasMany(MediaMetric::class, 'ig_media_id');
    }

    /** Valor de uma métrica já carregada (use with('metrics')). */
    public function metric(string $name): ?float
    {
        return $this->metrics->firstWhere('metric', $name)?->value;
    }

    public function isStory(): bool
    {
        return $this->media_product_type === 'STORY';
    }

    public function isReel(): bool
    {
        return $this->media_product_type === 'REELS';
    }

    public function typeLabel(): string
    {
        return match (true) {
            $this->isStory() => 'Story',
            $this->isReel() => 'Reel',
            $this->media_type === 'CAROUSEL_ALBUM' => 'Carrossel',
            $this->media_type === 'VIDEO' => 'Vídeo',
            default => 'Foto',
        };
    }
}
