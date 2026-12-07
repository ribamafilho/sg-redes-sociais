<?php

namespace App\Modules\Insights\Models;

use Illuminate\Database\Eloquent\Model;

class MediaMetric extends Model
{
    protected $table = 'ig_media_metrics';

    protected $fillable = ['ig_media_id', 'metric', 'value'];

    protected function casts(): array
    {
        return ['value' => 'float'];
    }
}
