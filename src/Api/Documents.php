<?php

declare(strict_types=1);

namespace Sigixo\Client\Api;

use Sigixo\Client\SigixoApiException;
use Sigixo\Client\Http;
use Psr\Http\Message\StreamInterface;

/**
 * Envío de documentos para su generación asíncrona.
 */
final class Documents
{
    /**
     * @param Http $http Transporte compartido.
     */
    public function __construct(private readonly Http $http)
    {
    }

    /**
     * Envía un documento; la generación ocurre en segundo plano.
     *
     * @param string|StreamInterface $content        Documento XML o JSON.
     * @param string                 $contentType    `application/xml`, `text/xml` o `application/json`.
     * @param string|null            $templateId     Plantilla a usar; si falta, la elige el servicio.
     * @param string|null            $idempotencyKey Clave de idempotencia; si falta se genera una.
     *
     * @return array<string, mixed> `jobId`, `status` y `warnings`.
     *
     * @throws SigixoApiException Si la API rechaza el documento (el error lleva el `jobId` rechazado).
     */
    public function submit(
        string|StreamInterface $content,
        string $contentType,
        ?string $templateId = null,
        ?string $idempotencyKey = null,
    ): array {
        return $this->http->json(
            'POST',
            '/api/v1/documents',
            ['templateId' => $templateId],
            ['Content-Type' => $contentType, 'Idempotency-Key' => $idempotencyKey ?? Http::newIdempotencyKey()],
            $content,
        );
    }
}
