<?php

declare(strict_types=1);

namespace Sigixo\Client\Api;

use Sigixo\Client\SigixoApiException;
use Sigixo\Client\Http;

/**
 * Consulta del consumo del plan.
 */
final class Usage
{
    /**
     * @param Http $http Transporte compartido.
     */
    public function __construct(private readonly Http $http)
    {
    }

    /**
     * Obtiene el consumo del período actual.
     *
     * @return array<string, mixed> `plan`, `monthlyDocuments` (null si no hay límite), `used`, período y contadores del mes.
     *
     * @throws SigixoApiException Si falla la consulta.
     */
    public function get(): array
    {
        return $this->http->json('GET', '/api/v1/usage');
    }
}
