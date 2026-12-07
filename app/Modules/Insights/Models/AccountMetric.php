<?php

namespace App\Modules\Insights\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class AccountMetric extends Model
{
    protected $table = 'ig_account_metrics';

    protected $fillable = ['instagram_account_id', 'date', 'metric', 'value'];

    protected function casts(): array
    {
        return ['value' => 'integer'];
    }

    /** Grava sempre como "Y-m-d" para que buscas e upserts por dia funcionem em qualquer banco. */
    protected function date(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ? Carbon::parse($value)->startOfDay() : null,
            set: fn ($value) => Carbon::parse($value)->toDateString(),
        );
    }
}
