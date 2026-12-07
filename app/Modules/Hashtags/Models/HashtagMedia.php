<?php

namespace App\Modules\Hashtags\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HashtagMedia extends Model
{
    protected $table = 'hashtag_media';

    protected $fillable = [
        'hashtag_id', 'ig_media_id', 'source', 'media_type', 'caption', 'permalink', 'media_url',
        'posted_at', 'like_count', 'comments_count',
    ];

    protected function casts(): array
    {
        return ['posted_at' => 'datetime'];
    }

    public function hashtag(): BelongsTo
    {
        return $this->belongsTo(Hashtag::class);
    }

    public function interactions(): int
    {
        return (int) $this->like_count + (int) $this->comments_count;
    }

    public function format(): string
    {
        return match ($this->media_type) {
            'VIDEO' => 'vídeo/reel',
            'CAROUSEL_ALBUM' => 'carrossel',
            default => 'foto',
        };
    }
}
