<?php

namespace App\Modules\Automations\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/** Configuração única das automações (uma linha só). */
class AutomationSetting extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'comments_enabled' => 'boolean',
            'dm_enabled' => 'boolean',
            'once_per_user' => 'boolean',
            'comments_enabled_at' => 'datetime',
            'dm_enabled_at' => 'datetime',
        ];
    }

    public static function current(): self
    {
        return self::query()->first() ?? self::create([]);
    }

    public function isQuiet(CarbonInterface $at): bool
    {
        if ($this->quiet_start === null || $this->quiet_end === null || $this->quiet_start === $this->quiet_end) {
            return false;
        }
        $hour = (int) $at->copy()->timezone(config('app.timezone'))->format('G');

        return $this->quiet_start < $this->quiet_end
            ? $hour >= $this->quiet_start && $hour < $this->quiet_end
            : $hour >= $this->quiet_start || $hour < $this->quiet_end;
    }

    /** Primeiro horário fora do silêncio a partir de $at (com alguns minutos aleatórios, como gente acordando). */
    public function afterQuiet(CarbonInterface $at): CarbonInterface
    {
        if (! $this->isQuiet($at)) {
            return $at;
        }
        $local = $at->copy()->timezone(config('app.timezone'));
        $end = $local->copy()->setTime($this->quiet_end, 0);
        if ($end->lte($local)) {
            $end->addDay();
        }

        return $end->addMinutes(random_int(5, 50))->timezone(config('app.timezone'));
    }
}
