<?php

declare(strict_types=1);

namespace Sigixo\Client;

use Sigixo\Client\Api\Batches;
use Sigixo\Client\Api\Documents;
use Sigixo\Client\Api\Jobs;
use Sigixo\Client\Api\Templates;
use Sigixo\Client\Api\Usage;
use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Psr7\HttpFactory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;

/**
 * Cliente de la API pública v1 de Sigixo.
 *
 * Sin configuración adicional usa Guzzle; para usar el cliente HTTP de la empresa se inyectan
 * un cliente PSR-18 y fábricas PSR-17.
 */
final class Client
{
    private readonly Http $http;
    private readonly Documents $documents;
    private readonly Jobs $jobs;
    private readonly Templates $templates;
    private readonly Usage $usage;
    private readonly Batches $batches;

    /**
     * @param string                       $baseUrl          Dirección base de la API, por ejemplo `https://api.ejemplo.com`.
     * @param string                       $token            Token de API (`sxk_...`).
     * @param float                        $timeout          Tiempo máximo por petición, en segundos (solo con el cliente por defecto).
     * @param int                          $maxRetries       Reintentos ante 429, 5xx y errores de red.
     * @param int                          $retryBaseDelayMs Espera base del retroceso exponencial, en milisegundos.
     * @param ClientInterface|null         $httpClient       Cliente PSR-18; por defecto Guzzle.
     * @param RequestFactoryInterface|null $requestFactory   Fábrica PSR-17 de peticiones.
     * @param StreamFactoryInterface|null  $streamFactory    Fábrica PSR-17 de streams.
     * @param string                       $userAgent        Valor del encabezado User-Agent.
     * @param callable|null                $logger           Recibe (string $message, array $context) en cada reintento; nunca recibe el token ni contenido.
     *
     * @throws \InvalidArgumentException Si falta la dirección o el token, o los reintentos son negativos.
     */
    public function __construct(
        string $baseUrl,
        string $token,
        float $timeout = 30.0,
        int $maxRetries = 2,
        int $retryBaseDelayMs = 500,
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        string $userAgent = 'sigixo-php/0.1.2',
        ?callable $logger = null,
    ) {
        if ($baseUrl === '' || $token === '') {
            throw new \InvalidArgumentException('baseUrl y token son obligatorios.');
        }
        if ($maxRetries < 0 || $retryBaseDelayMs < 0) {
            throw new \InvalidArgumentException('maxRetries y retryBaseDelayMs no pueden ser negativos.');
        }

        $factory = new HttpFactory();
        $this->http = new Http(
            rtrim($baseUrl, '/'),
            $token,
            $userAgent,
            $maxRetries,
            $retryBaseDelayMs,
            $httpClient ?? new GuzzleClient(['timeout' => $timeout]),
            $requestFactory ?? $factory,
            $streamFactory ?? $factory,
            $logger,
        );
        $this->documents = new Documents($this->http);
        $this->jobs = new Jobs($this->http);
        $this->templates = new Templates($this->http);
        $this->usage = new Usage($this->http);
        $this->batches = new Batches($this->http);
    }

    /**
     * Operaciones de envío de documentos.
     */
    public function documents(): Documents
    {
        return $this->documents;
    }

    /**
     * Operaciones sobre trabajos y sus resultados.
     */
    public function jobs(): Jobs
    {
        return $this->jobs;
    }

    /**
     * Operaciones sobre plantillas.
     */
    public function templates(): Templates
    {
        return $this->templates;
    }

    /**
     * Consulta de consumo del plan.
     */
    public function usage(): Usage
    {
        return $this->usage;
    }

    /**
     * Operaciones sobre lotes de documentos.
     */
    public function batches(): Batches
    {
        return $this->batches;
    }

    /**
     * Genera un documento y espera el resultado en la misma respuesta.
     *
     * @param string|StreamInterface $content        Documento XML o JSON, CSV, tabla DBF, planilla XLSX, o un `.p7m` o PDF que contiene el XML (hasta 2 MB).
     * @param string                 $contentType    `application/xml`, `text/xml`, `application/json`, `text/csv`, `application/vnd.dbf`, `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`, `application/pkcs7-mime` o `application/pdf`.
     * @param string|null            $format         `pdf`, `html`, `png`, `csv`, `xlsx` u `ods`. Sin formato, la API devuelve la salida de la
     *                                                regla cuyo origen es el token; si no hay, la única salida o, con varias, la PDF.
     * @param string|null            $templateId     Plantilla a usar; si falta, la elige el servicio.
     * @param string|null            $idempotencyKey Clave de idempotencia; si falta se genera una.
     * @param string|null            $ruleId         Una regla a pedido del token (ver `renderRules`): genera solo esa, sin entregarla
     *                                                ni guardar nada después de responder; `$format`, si se indica, tiene que ser el suyo,
     *                                                y `$idempotencyKey` se ignora. Con regla a pedido, un 408 es definitivo: la salida se
     *                                                descarta y hay que pedirla de nuevo.
     * @param TabularOptions|null    $tabular        Cómo se lee un CSV, una tabla DBF o un XLSX; con otro tipo la API lo rechaza (`SX-INPUT-010`).
     *
     * @return RenderResult Archivo generado y el identificador del trabajo.
     *
     * @throws SigixoApiException Si la API rechaza la petición (por ejemplo, 408 `SX-JOB-008` con el `jobId`; con `$ruleId` es definitivo).
     */
    public function render(
        string|StreamInterface $content,
        string $contentType,
        ?string $format = null,
        ?string $templateId = null,
        ?string $idempotencyKey = null,
        ?string $ruleId = null,
        ?TabularOptions $tabular = null,
    ): RenderResult {
        $response = $this->http->request(
            'POST',
            '/api/v1/render',
            ['format' => $format, 'templateId' => $templateId, 'ruleId' => $ruleId] + ($tabular?->toQuery() ?? []),
            ['Content-Type' => $contentType, 'Idempotency-Key' => $idempotencyKey ?? Http::newIdempotencyKey()],
            $content,
        );

        return new RenderResult(
            $response->getHeaderLine('X-Sigixo-Job-Id'),
            $response->getHeaderLine('Content-Type'),
            $response->getBody(),
        );
    }

    /**
     * Lista las reglas activas a pedido del token, para generarlas con `render(..., ruleId: ...)`.
     *
     * @return list<array{ruleId: string, name: string, format: string}> Las reglas; vacía si el token no tiene ninguna.
     *
     * @throws SigixoApiException Si falla la consulta.
     */
    public function renderRules(): array
    {
        return $this->http->json('GET', '/api/v1/render/rules');
    }
}
