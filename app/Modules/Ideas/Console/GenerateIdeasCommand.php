<?php

namespace App\Modules\Ideas\Console;

use App\Modules\Ideas\Models\ContentProfile;
use App\Modules\Ideas\Models\IdeaBatch;
use App\Modules\Ideas\Services\IdeaGenerator;
use App\Support\Ai\AiClient;
use Illuminate\Console\Command;

class GenerateIdeasCommand extends Command
{
    protected $signature = 'ideas:generate {--auto : cria o lote semanal automático, se estiver ligado}';

    protected $description = 'Gera as ideias de conteúdo pedidas (e o lote semanal automático)';

    public function handle(IdeaGenerator $generator, AiClient $ai): int
    {
        if ($this->option('auto')) {
            $profile = ContentProfile::current();
            $recent = IdeaBatch::where('created_at', '>=', now()->subDays(6))->exists();
            if (! $profile->exists || ! $profile->weekly_auto || ! $ai->isConfigured() || $recent) {
                $this->line('Lote semanal não necessário agora.');

                return self::SUCCESS;
            }
            IdeaBatch::create(['count' => $profile->ideas_per_batch, 'automatic' => true]);
        }

        // Pendentes, ou travados em "processando" há mais de 15 min (ex.: a hospedagem encerrou o processo).
        $batches = IdeaBatch::where('status', IdeaBatch::STATUS_PENDING)
            ->orWhere(fn ($q) => $q->where('status', IdeaBatch::STATUS_PROCESSING)
                ->where('started_at', '<', now()->subMinutes(15))
                ->where('attempts', '<', 3))
            ->orderBy('id')
            ->get();

        foreach ($batches as $batch) {
            @set_time_limit(300);
            $generator->run($batch);
            $batch->refresh();
            $this->line("Lote {$batch->id}: ".($batch->error ?? $batch->ideas()->count().' ideias'));
        }

        return self::SUCCESS;
    }
}
