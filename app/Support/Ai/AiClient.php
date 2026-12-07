<?php

namespace App\Support\Ai;

/**
 * Ponto único de acesso à IA. Os módulos pedem uma resposta em JSON que siga um schema;
 * nos testes, uma implementação falsa substitui esta interface.
 */
interface AiClient
{
    public function isConfigured(): bool;

    /**
     * @param  array<string, mixed>  $schema  JSON Schema da resposta
     * @return array{data: array<string, mixed>, model: string, input_tokens: int, output_tokens: int}
     *
     * @throws AiException
     */
    public function json(string $system, string $prompt, array $schema, int $maxTokens = 16000): array;
}
