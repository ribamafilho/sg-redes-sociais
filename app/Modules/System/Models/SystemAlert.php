<?php

namespace App\Modules\System\Models;

use Illuminate\Database\Eloquent\Model;

class SystemAlert extends Model
{
    protected $fillable = ['key', 'level', 'title', 'message', 'occurrences', 'last_seen_at', 'emailed_at', 'resolved_at'];

    protected function casts(): array
    {
        return ['last_seen_at' => 'datetime', 'emailed_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    public function scopeOpen($query)
    {
        return $query->whereNull('resolved_at');
    }
}
