<?php

namespace App\Modules\Ideas\Services;

use App\Modules\Ideas\Models\ContentProfile;
use App\Modules\Ideas\Models\Idea;
use App\Modules\Ideas\Models\IdeaBatch;
use App\Support\Ai\AiClient;
use App\Support\Ai\AiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/** Gera ideias de conteúdo com roteiro, adaptadas ao nicho, a partir do que está engajando. */
class IdeaGenerator
{
    public function __construct(
        private readonly AiClient $ai,
        private readonly IdeaSources $sources,
    ) {}

    public function run(IdeaBatch $batch): void
    {
        $batch->update([
            'status' => IdeaBatch::STATUS_PROCESSING,
            'started_at' => now(),
            'attempts' => $batch->attempts + 1,
            'error' => null,
        ]);

        try {
            $sources = $this->sources->collect();
            $result = $this->ai->json($this->system(), $this->prompt($batch, $sources['text']), $this->schema());
        } catch (AiException $e) {
            $batch->update(['status' => IdeaBatch::STATUS_FAILED, 'error' => $e->getMessage(), 'finished_at' => now()]);
            \App\Support\System\Activity::log('ideias', 'falhou', 'Geração de ideias falhou: '.$e->getMessage(), ['lote' => $batch->id]);
            if ($batch->automatic) {
                \App\Support\System\Alerts::raise('ideias:ia', 'Ideias da semana não foram geradas', $e->getMessage());
            }

            return;
        }

        $ideas = $result['data']['ideas'] ?? [];
        DB::transaction(function () use ($batch, $ideas, $sources, $result) {
            foreach ($ideas as $raw) {
                if (empty($raw['title']) || empty($raw['hook'])) {
                    continue;
                }
                $inspirations = [];
                foreach ((array) ($raw['inspired_by'] ?? []) as $ref) {
                    $ref = strtoupper(trim((string) $ref, '[] '));
                    if (isset($sources['refs'][$ref])) {
                        $inspirations[] = $sources['refs'][$ref] + ['ref' => $ref];
                    }
                }
                Idea::create([
                    'idea_batch_id' => $batch->id,
                    'title' => mb_substr($raw['title'], 0, 250),
                    'format' => array_key_exists($raw['format'] ?? '', Idea::FORMATS) ? $raw['format'] : 'reel',
                    'hook' => $raw['hook'],
                    'script' => array_values(array_filter((array) ($raw['script'] ?? []), 'is_array')),
                    'caption' => $raw['caption'] ?? null,
                    'hashtags' => $raw['hashtags'] ?? null,
                    'cta' => $raw['cta'] ?? null,
                    'why' => $raw['why'] ?? null,
                    'inspirations' => $inspirations,
                ]);
            }

            $batch->update([
                'status' => IdeaBatch::STATUS_DONE,
                'model' => $result['model'],
                'input_tokens' => $result['input_tokens'],
                'output_tokens' => $result['output_tokens'],
                'finished_at' => now(),
            ]);
        });

        \App\Support\System\Alerts::resolve('ideias:ia');
        \App\Support\System\Activity::log('ideias', 'geradas', count($ideas).' ideias de conteúdo geradas', ['lote' => $batch->id]);
        Log::info("Lote de ideias {$batch->id}: ".count($ideas).' ideias', ['tokens' => [$result['input_tokens'], $result['output_tokens']]]);
    }

    private function system(): string
    {
        return <<<'TXT'
        Você é estrategista de conteúdo e roteirista de Instagram para pequenas e médias empresas brasileiras.
        Seu trabalho é transformar o que está funcionando no nicho em ideias prontas para gravar, adaptadas à marca do cliente.

        Como trabalhar:
        - Use as referências como inspiração de formato, gancho e assunto. Nunca copie legenda, roteiro ou identidade de outra marca: adapte para a voz e a realidade do cliente.
        - Roteiros devem ser gravados por uma equipe pequena, com celular, em até 1 dia. Nada de produção cara.
        - Reels: de 15 a 45 segundos. O gancho precisa prender nos 2 primeiros segundos e funcionar sem som (texto na tela).
        - Carrossel: de 5 a 8 telas, com uma ideia clara por tela e a última tela com chamada para ação.
        - Story: sequência de 3 a 5 telas, com enquete, caixa de pergunta ou link quando fizer sentido.
        - Varie formatos e ângulos (educativo, bastidores, prova social, humor leve, dúvida frequente, mito x verdade, tendência).
        - Respeite o que o cliente pediu para evitar. Não invente números, preços, coberturas ou promoções.
        - Escreva tudo em português do Brasil, com linguagem natural.
        - Em "inspired_by", cite os códigos das referências usadas (ex.: C2, H5, P1). Use lista vazia se a ideia for original.
        TXT;
    }

    private function prompt(IdeaBatch $batch, string $sources): string
    {
        $p = ContentProfile::current();
        $recent = Idea::latest()->limit(30)->pluck('title')->all();

        $parts = [
            "# Sobre a marca",
            "Negócio: {$p->business}",
            $p->audience ? "Público: {$p->audience}" : null,
            $p->region ? "Região de atuação: {$p->region}" : null,
            $p->tone ? "Tom de voz: {$p->tone}" : null,
            $p->offer ? "Chamada para ação principal: {$p->offer}" : null,
            $p->avoid ? "Evitar: {$p->avoid}" : null,
            '',
            "# Referências",
            $sources !== '' ? $sources : 'Ainda não há dados coletados de concorrentes, hashtags ou da conta. Baseie-se no nicho e em formatos que costumam funcionar no Instagram.',
            '',
            $recent ? "# Ideias já sugeridas antes (não repita)\n- ".implode("\n- ", $recent) : null,
            '',
            "# Pedido",
            sprintf('Crie %d ideias de conteúdo para os próximos dias, com pelo menos metade em formato reel.', $batch->count),
            $batch->focus ? "Foco pedido para estas ideias: {$batch->focus}" : null,
            'Para cada ideia, entregue: título curto, formato, gancho, roteiro em partes (o que aparece, o que é falado e o texto na tela), legenda pronta, de 5 a 10 hashtags, chamada para ação e por que deve funcionar com base nas referências.',
        ];

        return implode("\n", array_filter($parts, fn ($l) => $l !== null));
    }

    private function schema(): array
    {
        $string = ['type' => 'string'];

        return [
            'type' => 'object',
            'properties' => [
                'ideas' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'properties' => [
                            'title' => $string,
                            'format' => ['type' => 'string', 'enum' => array_keys(Idea::FORMATS)],
                            'hook' => $string,
                            'script' => [
                                'type' => 'array',
                                'items' => [
                                    'type' => 'object',
                                    'properties' => [
                                        'part' => $string,
                                        'visual' => $string,
                                        'speech' => $string,
                                        'on_screen' => $string,
                                    ],
                                    'required' => ['part', 'visual', 'speech', 'on_screen'],
                                    'additionalProperties' => false,
                                ],
                            ],
                            'caption' => $string,
                            'hashtags' => $string,
                            'cta' => $string,
                            'why' => $string,
                            'inspired_by' => ['type' => 'array', 'items' => $string],
                        ],
                        'required' => ['title', 'format', 'hook', 'script', 'caption', 'hashtags', 'cta', 'why', 'inspired_by'],
                        'additionalProperties' => false,
                    ],
                ],
            ],
            'required' => ['ideas'],
            'additionalProperties' => false,
        ];
    }
}
