<?php

namespace App\Support\Meta;

use RuntimeException;

/**
 * Erro retornado pela Graph API da Meta.
 */
class MetaApiException extends RuntimeException
{
    /** Códigos de erro da Meta que indicam limite de uso atingido. */
    private const RATE_LIMIT_CODES = [4, 17, 32, 613, 80002];

    public function __construct(
        string $message,
        public readonly ?int $metaCode = null,
        public readonly ?int $metaSubcode = null,
        public readonly int $httpStatus = 0,
    ) {
        parent::__construct($message, $metaCode ?? 0);
    }

    public function isRateLimit(): bool
    {
        return in_array($this->metaCode, self::RATE_LIMIT_CODES, true);
    }

    /** Token expirado, revogado ou sem permissão (o usuário precisa reconectar). */
    public function isAuthError(): bool
    {
        return $this->metaCode === 190;
    }
}
