<?php

namespace App\Modules\Hashtags\Models;

use Illuminate\Database\Eloquent\Model;

class HashtagQuery extends Model
{
    public $timestamps = false;

    protected $fillable = ['name', 'queried_at'];

    protected function casts(): array
    {
        return ['queried_at' => 'datetime'];
    }
}
