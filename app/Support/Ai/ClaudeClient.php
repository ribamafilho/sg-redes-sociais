<?php

namespace App\Support\Ai;

use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIStatusException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use GuzzleHttp\Client as GuzzleClient;

/** Implementação com o Claude, pela SDK oficial da Anthropic. */
class ClaudeClient implements AiClient
{
    public function __construct(
        private readonly ?string $apiKey,
        private readonly string $model,
        private readonly string $effort,
        private readonly int $timeout,
    ) {}

    public static function fromConfig(): self
    {
        return new self(config('ai.anthropic_key'), config('ai.model'), config('ai.effort'), (int) config('ai.timeout'));
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    public function json(string $system, string $prompt, array $schema, int $maxTokens = 16000): array
    {
        if (! $this->isConfigured()) {
            throw new AiException('A chave da IA não está configurada. Coloque ANTHROPIC_API_KEY no arquivo .env do servidor.');
        }

        $client = new Client(apiKey: $this->apiKey, requestOptions: [
            'transporter' => new GuzzleClient(['timeout' => $this->timeout]),
            'maxRetries' => 2,
        ]);

        try {
            $message = $client->beta->messages->create(
                model: $this->model,
                maxTokens: $maxTokens,
                system: $system,
                messages: [['role' => 'user', 'content' => $prompt]],
                thinking: ['type' => 'adaptive'],
                outputConfig: [
                    'effort' => $this->effort,
                    'format' => ['type' => 'json_schema', 'schema' => $schema],
                ],
                // Se o modelo principal recusar, a própria API tenta outro modelo adequado.
                betas: ['server-side-fallback-2026-07-01'],
                fallbacks: 'default',
            );
        } catch (AuthenticationException|PermissionDeniedException) {
            throw new AiException('A chave da IA (ANTHROPIC_API_KEY) foi recusada. Confira se ela está correta e ativa.');
        } catch (RateLimitException) {
            throw new AiException('Limite de uso da IA atingido agora. Tente de novo em alguns minutos.');
        } catch (APIStatusException $e) {
            throw new AiException('A IA respondeu com erro: '.$e->getMessage());
        } catch (APIConnectionException $e) {
            throw new AiException('Não foi possível falar com a IA (tempo esgotado ou sem conexão). Tente de novo.');
        }

        if ($message->stopReason === 'refusal') {
            throw new AiException('A IA recusou este pedido. Ajuste o perfil do nicho ou o tema e tente de novo.');
        }
        if ($message->stopReason === 'max_tokens') {
            throw new AiException('A resposta da IA ficou longa demais e foi cortada. Peça menos ideias de uma vez.');
        }

        $text = '';
        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }
        $data = json_decode($text, true);
        if (! is_array($data)) {
            throw new AiException('A IA devolveu uma resposta em formato inesperado. Tente de novo.');
        }

        return [
            'data' => $data,
            'model' => (string) $message->model,
            'input_tokens' => (int) $message->usage->inputTokens,
            'output_tokens' => (int) $message->usage->outputTokens,
        ];
    }
}
