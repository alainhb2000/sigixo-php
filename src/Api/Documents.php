<?php

declare(strict_types=1);

namespace Sigixo\Client\Api;

use Sigixo\Client\SigixoApiException;
use Sigixo\Client\Http;
use Sigixo\Client\TabularOptions;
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
     * @param string|StreamInterface $content        Documento XML o JSON, CSV, tabla DBF, planilla XLSX, o un `.p7m` o PDF que contiene el XML.
     * @param string                 $contentType    `application/xml`, `text/xml`, `application/json`, `text/csv`, `application/vnd.dbf`, `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`, `application/pkcs7-mime` o `application/pdf`.
     * @param string|null            $templateId     Plantilla a usar; si falta, la elige el servicio.
     * @param string|null            $idempotencyKey Clave de idempotencia; si falta se genera una.
     * @param TabularOptions|null    $tabular        Cómo se lee un CSV, una tabla DBF o un XLSX; con otro tipo la API lo rechaza (`SX-INPUT-010`).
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
        ?TabularOptions $tabular = null,
    ): array {
        return $this->http->json(
            'POST',
            '/api/v1/documents',
            ['templateId' => $templateId] + ($tabular?->toQuery() ?? []),
            ['Content-Type' => $contentType, 'Idempotency-Key' => $idempotencyKey ?? Http::newIdempotencyKey()],
            $content,
        );
    }
}
