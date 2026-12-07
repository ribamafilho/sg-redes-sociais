<?php

namespace App\Modules\Competitors\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompetitorMedia extends Model
{
    protected $table = 'competitor_media';

    protected $fillable = [
        'competitor_id', 'ig_media_id', 'media_type', 'media_product_type', 'caption', 'permalink',
        'media_url', 'thumbnail_url', 'posted_at', 'like_count', 'comments_count', 'view_count',
    ];

    protected function casts(): array
    {
        return ['posted_at' => 'datetime'];
    }

    public function competitor(): BelongsTo
    {
        return $this->belongsTo(Competitor::class);
    }

    /** reel, carrossel, foto ou vídeo. */
    public function format(): string
    {
        return match (true) {
            $this->media_product_type === 'REELS' => 'reel',
            $this->media_type === 'CAROUSEL_ALBUM' => 'carrossel',
            $this->media_type === 'VIDEO' => 'video',
            default => 'foto',
        };
    }

    public function interactions(): int
    {
        return (int) $this->like_count + (int) $this->comments_count;
    }

    public function thumb(): ?string
    {
        return $this->thumbnail_url ?: ($this->media_type === 'VIDEO' ? null : $this->media_url);
    }
}
