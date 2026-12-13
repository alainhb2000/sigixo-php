<?php

declare(strict_types=1);

namespace Sigixo\Client\Api;

use Sigixo\Client\FileResult;
use Sigixo\Client\SigixoApiException;
use Sigixo\Client\SigixoTimeoutException;
use Sigixo\Client\Http;

/**
 * Consulta de trabajos y descarga de sus salidas.
 */
final class Jobs
{
    private const FINAL_STATUSES = [1, 3, 4, 5, 6];

    /**
     * @param Http $http Transporte compartido.
     */
    public function __construct(private readonly Http $http)
    {
    }

    /**
     * Obtiene el detalle de un trabajo.
     *
     * @param string $jobId Identificador del trabajo.
     *
     * @return array<string, mixed> Detalle del trabajo.
     *
     * @throws SigixoApiException Si el trabajo no existe (`SX-JOB-001`) o falla la consulta.
     */
    public function get(string $jobId): array
    {
        return $this->http->json('GET', '/api/v1/jobs/' . rawurlencode($jobId));
    }

    /**
     * Lista trabajos con paginación por cursor.
     *
     * @param int|string|null $status Estados a filtrar: números de `JobStatus` separados por comas, por ejemplo `3,5`.
     * @param string|null     $from   Fecha inicial (ISO 8601).
     * @param string|null     $to     Fecha final (ISO 8601).
     * @param string|null     $cursor Cursor devuelto como `next` en la página anterior.
     * @param int|null        $limit  Cantidad máxima de elementos.
     * @param 'asc'|'desc'|null $order `desc` (por defecto, del más reciente al más antiguo) o `asc` (del más antiguo al más reciente); si es null no se envía.
     *
     * @return array<string, mixed> `items` y `next`.
     *
     * @throws SigixoApiException Si falla la consulta.
     */
    public function list(
        int|string|null $status = null,
        ?string $from = null,
        ?string $to = null,
        ?string $cursor = null,
        ?int $limit = null,
        ?string $order = null,
    ): array {
        return $this->http->json('GET', '/api/v1/jobs', [
            'status' => $status,
            'from' => $from,
            'to' => $to,
            'cursor' => $cursor,
            'limit' => $limit,
            'order' => $order,
        ]);
    }

    /**
     * Obtiene el listado de salidas generadas por un trabajo.
     *
     * @param string $jobId Identificador del trabajo.
     *
     * @return array<string, mixed> `status` y `outputs`.
     *
     * @throws SigixoApiException Si falla la consulta.
     */
    public function result(string $jobId): array
    {
        return $this->http->json('GET', '/api/v1/jobs/' . rawurlencode($jobId) . '/result');
    }

    /**
     * Descarga una salida de un trabajo.
     *
     * @param string $jobId  Identificador del trabajo.
     * @param string $ruleId Identificador de la regla que generó la salida.
     * @param int    $index  Posición de la salida dentro de la regla.
     *
     * @return FileResult Tipo de contenido y stream PSR-7 del archivo.
     *
     * @throws SigixoApiException Si la salida no existe o venció (`SX-JOB-007`).
     */
    public function download(string $jobId, string $ruleId, int $index): FileResult
    {
        return $this->http->file(
            '/api/v1/jobs/' . rawurlencode($jobId) . '/result/' . rawurlencode($ruleId) . '/' . $index,
        );
    }

    /**
     * Consulta el trabajo hasta que llega a un estado final (rechazado, generado, falló, entregado o entregado en parte).
     *
     * @param string $jobId          Identificador del trabajo.
     * @param float  $timeoutSeconds Tiempo máximo de espera, en segundos.
     * @param int    $pollIntervalMs Pausa entre consultas, en milisegundos.
     *
     * @return array<string, mixed> Detalle del trabajo en su estado final.
     *
     * @throws SigixoTimeoutException Si se agota el tiempo de espera.
     * @throws SigixoApiException     Si falla alguna consulta.
     */
    public function waitForCompletion(string $jobId, float $timeoutSeconds = 300.0, int $pollIntervalMs = 1000): array
    {
        $deadline = microtime(true) + $timeoutSeconds;
        while (true) {
            $job = $this->get($jobId);
            if (in_array($job['status'] ?? null, self::FINAL_STATUSES, true)) {
                return $job;
            }
            if (microtime(true) + $pollIntervalMs / 1000 > $deadline) {
                throw new SigixoTimeoutException($jobId);
            }
            usleep($pollIntervalMs * 1000);
        }
    }
}
