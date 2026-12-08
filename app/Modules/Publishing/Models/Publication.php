<?php

namespace App\Modules\Publishing\Models;

use App\Modules\Accounts\Models\InstagramAccount;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Publication extends Model
{
    public const TYPE_POST = 'post';

    public const TYPE_CAROUSEL = 'carousel';

    public const TYPE_REEL = 'reel';

    public const TYPE_STORY = 'story';

    public const TYPES = [
        self::TYPE_POST => 'Post (foto)',
        self::TYPE_CAROUSEL => 'Carrossel',
        self::TYPE_REEL => 'Reel',
        self::TYPE_STORY => 'Story',
    ];

    public const STATUS_SCHEDULED = 'scheduled';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_FAILED = 'failed';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_LABELS = [
        self::STATUS_SCHEDULED => 'Agendada',
        self::STATUS_PROCESSING => 'Enviando',
        self::STATUS_PUBLISHED => 'Publicada',
        self::STATUS_FAILED => 'Falhou',
        self::STATUS_CANCELLED => 'Cancelada',
    ];

    /** Limite da Meta para marcações (user_tags) por mídia. */
    public const MAX_MENTIONS = 20;

    /** Reel de teste: como ele passa a aparecer para os seguidores. */
    public const TRIAL_GRADUATIONS = [
        'MANUAL' => 'Eu decido pelo app do Instagram',
        'SS_PERFORMANCE' => 'Automaticamente, se for bem com quem não me segue',
    ];

    /** Limite da Meta para colaboradores (collab) por post, carrossel ou reel. */
    public const MAX_COLLABORATORS = 3;

    /** Tipos que aceitam colaboradores e localização na API. */
    public const COLLAB_TYPES = [self::TYPE_POST, self::TYPE_CAROUSEL, self::TYPE_REEL];

    protected $fillable = [
        'instagram_account_id', 'type', 'caption', 'mentions', 'skipped_mentions', 'share_to_feed', 'trial_graduation', 'cover_path', 'collaborators', 'location_id', 'location_name', 'scheduled_at', 'status',
        'container_id', 'ig_media_id', 'permalink', 'error', 'attempts', 'processing_started_at',
        'published_at', 'created_by', 'media_removed_at',
    ];

    protected function casts(): array
    {
        return [
            'mentions' => 'array',
            'skipped_mentions' => 'array',
            'collaborators' => 'array',
            'share_to_feed' => 'boolean',
            'scheduled_at' => 'datetime',
            'processing_started_at' => 'datetime',
            'published_at' => 'datetime',
            'media_removed_at' => 'datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(InstagramAccount::class, 'instagram_account_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(PublicationItem::class)->orderBy('position');
    }

    public function coverUrl(): ?string
    {
        return $this->cover_path ? app(\App\Modules\Publishing\Services\MediaStorage::class)->url($this->cover_path) : null;
    }

    /**
     * Miniatura para as listas: capa, primeira foto ou primeiro vídeo do servidor.
     * Depois que as mídias saem do servidor, usa a imagem que a Meta guarda do post.
     *
     * @return array{url: string, video: bool}|null
     */
    public function preview(): ?array
    {
        if ($this->media_removed_at) {
            $meta = $this->ig_media_id
                ? \App\Modules\Insights\Models\Media::where('ig_media_id', $this->ig_media_id)->first()
                : null;
            $url = $meta?->thumbnail_url ?: ($meta && $meta->media_type !== 'VIDEO' ? $meta->media_url : null);

            return $url ? ['url' => $url, 'video' => false] : null;
        }
        if ($this->cover_path) {
            return ['url' => $this->coverUrl(), 'video' => false];
        }
        $first = $this->items->first();

        return $first ? ['url' => $first->url(), 'video' => $first->isVideo()] : null;
    }

    public function hasVideo(): bool
    {
        return $this->items->contains(fn (PublicationItem $i) => $i->isVideo());
    }

    public function isEditable(): bool
    {
        return in_array($this->status, [self::STATUS_SCHEDULED, self::STATUS_FAILED], true);
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function statusLabel(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
