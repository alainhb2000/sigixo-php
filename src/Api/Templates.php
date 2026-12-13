<?php

declare(strict_types=1);

namespace Sigixo\Client\Api;

use Sigixo\Client\SigixoApiException;
use Sigixo\Client\Http;

/**
 * Consulta de plantillas y sus versiones.
 */
final class Templates
{
    /**
     * @param Http $http Transporte compartido.
     */
    public function __construct(private readonly Http $http)
    {
    }

    /**
     * Lista plantillas con paginación.
     *
     * @param int|null    $page     Número de página.
     * @param int|null    $pageSize Tamaño de página.
     * @param string|null $q        Texto a buscar.
     * @param string|null $format   Formato de salida a filtrar.
     * @param string|null $status   Estado a filtrar.
     *
     * @return array<string, mixed> `items`, `total`, `page` y `pageSize`.
     *
     * @throws SigixoApiException Si falla la consulta.
     */
    public function list(
        ?int $page = null,
        ?int $pageSize = null,
        ?string $q = null,
        ?string $format = null,
        ?string $status = null,
    ): array {
        return $this->http->json('GET', '/api/v1/templates', [
            'page' => $page,
            'pageSize' => $pageSize,
            'q' => $q,
            'format' => $format,
            'status' => $status,
        ]);
    }

    /**
     * Lista las versiones de una plantilla.
     *
     * @param string $templateId Identificador de la plantilla.
     *
     * @return array<int, array<string, mixed>> Versiones de la plantilla.
     *
     * @throws SigixoApiException Si falla la consulta.
     */
    public function versions(string $templateId): array
    {
        return $this->http->json('GET', '/api/v1/templates/' . rawurlencode($templateId) . '/versions');
    }
}
