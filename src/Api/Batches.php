<?php

declare(strict_types=1);

namespace Sigixo\Client\Api;

use Sigixo\Client\FileResult;
use Sigixo\Client\SigixoApiException;
use Sigixo\Client\Http;
use Sigixo\Client\TabularOptions;
use GuzzleHttp\Psr7\MultipartStream;
use GuzzleHttp\Psr7\Utils;
use Psr\Http\Message\StreamInterface;

/**
 * Lotes de documentos: creación y seguimiento.
 */
final class Batches
{
    private const CONTENT_TYPES = [
        'zip' => 'application/zip',
        'csv' => 'text/csv',
        'dbf' => 'application/vnd.dbf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
    ];

    /**
     * @param Http $http Transporte compartido.
     */
    public function __construct(private readonly Http $http)
    {
    }

    /**
     * Crea un lote.
     *
     * @param string                                                                          $kind           `zip`, `csv`, `dbf`, `xlsx` o `files` (multipart).
     * @param string|StreamInterface|null                                                     $content        Cuerpo del lote; no se usa con `files`.
     * @param string|null                                                                     $templateId     Plantilla a usar.
     * @param string|null                                                                     $idempotencyKey Clave de idempotencia; si falta se genera una.
     * @param list<array{filename: string, content: string|resource|StreamInterface}>|null    $files          Archivos XML o JSON para `kind = files`.
     * @param string|null                                                                     $groupBy        Columna que separa los documentos de un CSV, una tabla DBF o un XLSX: sale uno por cada valor distinto. Obligatoria con esos formatos.
     * @param TabularOptions|null                                                             $tabular        Cómo se lee el CSV, la tabla DBF o el XLSX.
     *
     * @return array<string, mixed> `batchId`, `status` y `total`.
     *
     * @throws \InvalidArgumentException Si el tipo es desconocido o falta el contenido o los archivos.
     * @throws SigixoApiException        Si la API rechaza el lote (por ejemplo, 413 `SX-QUOTA-004`, o 422 `SX-BATCH-004` si falta `$groupBy`).
     */
    public function create(
        string $kind,
        string|StreamInterface|null $content = null,
        ?string $templateId = null,
        ?string $idempotencyKey = null,
        ?array $files = null,
        ?string $groupBy = null,
        ?TabularOptions $tabular = null,
    ): array {
        $headers = ['Idempotency-Key' => $idempotencyKey ?? Http::newIdempotencyKey()];

        if ($kind === 'files') {
            if ($files === null || $files === []) {
                throw new \InvalidArgumentException('Con kind = files hay que indicar al menos un archivo.');
            }
            $parts = [];
            foreach ($files as $file) {
                $parts[] = ['name' => 'files', 'filename' => $file['filename'], 'contents' => Utils::streamFor($file['content'])];
            }
            $body = new MultipartStream($parts);
            $headers['Content-Type'] = 'multipart/form-data; boundary=' . $body->getBoundary();
        } else {
            if (!isset(self::CONTENT_TYPES[$kind])) {
                throw new \InvalidArgumentException('Tipo de lote desconocido: ' . $kind . '.');
            }
            if ($content === null) {
                throw new \InvalidArgumentException('Falta el contenido del lote.');
            }
            $body = $content;
            $headers['Content-Type'] = self::CONTENT_TYPES[$kind];
        }

        return $this->http->json(
            'POST',
            '/api/v1/batches',
            ['templateId' => $templateId, 'groupBy' => $groupBy] + ($tabular?->toQuery() ?? []),
            $headers,
            $body,
        );
    }

    /**
     * Obtiene el estado de un lote.
     *
     * @param string $batchId Identificador del lote.
     *
     * @return array<string, mixed> Estado y contadores.
     *
     * @throws SigixoApiException Si el lote no existe (`SX-BATCH-001`) o falla la consulta.
     */
    public function get(string $batchId): array
    {
        return $this->http->json('GET', '/api/v1/batches/' . rawurlencode($batchId));
    }

    /**
     * Lista los documentos de un lote con paginación por cursor.
     *
     * @param string      $batchId Identificador del lote.
     * @param string|null $status  `pending`, `succeeded` o `failed`.
     * @param string|null $cursor  Cursor devuelto como `next` en la página anterior.
     * @param int|null    $limit   Cantidad máxima de elementos.
     *
     * @return array<string, mixed> `items` y `next`.
     *
     * @throws SigixoApiException Si falla la consulta.
     */
    public function items(string $batchId, ?string $status = null, ?string $cursor = null, ?int $limit = null): array
    {
        return $this->http->json(
            'GET',
            '/api/v1/batches/' . rawurlencode($batchId) . '/items',
            ['status' => $status, 'cursor' => $cursor, 'limit' => $limit],
        );
    }

    /**
     * Reintenta solo los documentos fallidos del lote, sin cobrarlos otra vez.
     *
     * @param string $batchId Identificador del lote.
     *
     * @return array<string, mixed> `retried` con la cantidad de documentos reencolados.
     *
     * @throws SigixoApiException Si el lote sigue en proceso (409 `SX-BATCH-002`) o falla la operación.
     */
    public function retryFailed(string $batchId): array
    {
        return $this->http->json('POST', '/api/v1/batches/' . rawurlencode($batchId) . '/retry');
    }
}
