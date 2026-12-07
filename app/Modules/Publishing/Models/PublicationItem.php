<?php

namespace App\Modules\Publishing\Models;

use App\Modules\Publishing\Services\MediaStorage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PublicationItem extends Model
{
    protected $fillable = ['publication_id', 'position', 'kind', 'path', 'container_id'];

    public function publication(): BelongsTo
    {
        return $this->belongsTo(Publication::class);
    }

    public function isVideo(): bool
    {
        return $this->kind === 'video';
    }

    public function url(): string
    {
        return app(MediaStorage::class)->url($this->path);
    }
}
