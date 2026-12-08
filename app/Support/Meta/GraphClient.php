<?php

namespace App\Support\Meta;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Cliente central da Graph API. Todos os módulos falam com a Meta por aqui,
 * para que versão, timeout, tratamento de erro e registro de uso fiquem num só lugar.
 */
class GraphClient
{
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $version,
        private readonly int $timeout = 20,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            rtrim(config('meta.graph_url'), '/'),
            config('meta.graph_version'),
            (int) config('meta.timeout', 20),
        );
    }

    public function get(string $path, array $query = [], ?string $token = null): array
    {
        return $this->request('GET', $path, $query, $token);
    }

    public function post(string $path, array $data = [], ?string $token = null): array
    {
        return $this->request('POST', $path, $data, $token);
    }

    /**
     * Percorre uma lista paginada (campo "paging.next") até $maxPages páginas.
     */
    public function getAllPages(string $path, array $query, string $token, int $maxPages = 10): array
    {
        $items = [];
        $after = null;

        for ($page = 0; $page < $maxPages; $page++) {
            $params = $after ? $query + ['after' => $after] : $query;
            $body = $this->get($path, $params, $token);
            array_push($items, ...($body['data'] ?? []));

            $after = $body['paging']['cursors']['after'] ?? null;
            if (! $after || empty($body['paging']['next'])) {
                break;
            }
        }

        return $items;
    }

    public function url(string $path): string
    {
        return $this->baseUrl.'/'.$this->version.'/'.ltrim($path, '/');
    }

    private function request(string $method, string $path, array $params, ?string $token): array
    {
        if ($token !== null) {
            $params['access_token'] = $token;
        }

        try {
            $pending = Http::timeout($this->timeout)->acceptJson();
            /** @var Response $response */
            $response = $method === 'GET'
                ? $pending->get($this->url($path), $params)
                : $pending->asForm()->post($this->url($path), $params);
        } catch (ConnectionException $e) {
            throw new MetaApiException('Falha de conexão com a Meta: '.$e->getMessage());
        }

        $this->logUsage($response);

        $body = $response->json() ?? [];

        if ($response->failed() || isset($body['error'])) {
            $error = $body['error'] ?? [];
            throw new MetaApiException(
                $error['message'] ?? 'Erro desconhecido da Graph API',
                isset($error['code']) ? (int) $error['code'] : null,
                isset($error['error_subcode']) ? (int) $error['error_subcode'] : null,
                $response->status(),
            );
        }

        return $body;
    }

    /** Registra o uso informado pela Meta quando passar de 75%, para evitar bloqueios. */
    private function logUsage(Response $response): void
    {
        $highest = null;
        foreach (['X-App-Usage', 'X-Business-Use-Case-Usage'] as $header) {
            $value = $response->header($header);
            if ($value === '' || $value === null) {
                continue;
            }
            $usage = json_decode($value, true);
            $max = $this->maxPercent($usage);
            $highest = max($highest ?? 0, $max);
            if ($max >= 75) {
                Log::warning("Uso da Graph API alto ({$max}%)", [$header => $usage]);
            }
        }
        if ($highest !== null) {
            MetaUsage::record($highest);
        }
    }

    private function maxPercent(mixed $data): int
    {
        if (! is_array($data)) {
            return 0;
        }
        $max = 0;
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $max = max($max, $this->maxPercent($value));
            } elseif (is_numeric($value) && in_array($key, ['call_count', 'total_cputime', 'total_time'], true)) {
                $max = max($max, (int) $value);
            }
        }

        return $max;
    }
}
