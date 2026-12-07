<?php

namespace App\Modules\Competitors\Models;

use Illuminate\Database\Eloquent\Model;

class CompetitorSnapshot extends Model
{
    protected $fillable = ['competitor_id', 'date', 'followers_count', 'follows_count', 'media_count'];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /** Grava sempre como Y-m-d, para a chave única funcionar igual no MySQL e no SQLite. */
    public function setDateAttribute($value): void
    {
        $this->attributes['date'] = \Illuminate\Support\Carbon::parse($value)->toDateString();
    }
}
