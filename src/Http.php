<?php

declare(strict_types=1);

namespace Sigixo\Client;

use Psr\Http\Client\ClientExceptionInterface;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;

/**
 * Transporte común: arma las peticiones, agrega autenticación y reintenta ante 429, 5xx y fallos de red.
 *
 * Es interno del SDK; el uso normal pasa por {@see Client}. Nunca registra el token ni el contenido enviado.
 */
final class Http
{
    private const MAX_RETRY_DELAY_MS = 60000;

    private readonly ?\Closure $logger;

    /**
     * @param string                  $baseUrl          Dirección base de la API, sin barra final.
     * @param string                  $token            Token de API (`sxk_...`).
     * @param string                  $userAgent        Valor del encabezado User-Agent.
     * @param int                     $maxRetries       Reintentos máximos ante 429, 5xx y errores de red.
     * @param int                     $retryBaseDelayMs Espera base del retroceso exponencial, en milisegundos.
     * @param ClientInterface         $client           Cliente PSR-18.
     * @param RequestFactoryInterface $requests         Fábrica PSR-17 de peticiones.
     * @param StreamFactoryInterface  $streams          Fábrica PSR-17 de streams.
     * @param callable|null           $logger           Recibe (string $message, array $context); opcional.
     */
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $token,
        private readonly string $userAgent,
        private readonly int $maxRetries,
        private readonly int $retryBaseDelayMs,
        private readonly ClientInterface $client,
        private readonly RequestFactoryInterface $requests,
        private readonly StreamFactoryInterface $streams,
        ?callable $logger = null,
    ) {
        $this->logger = $logger === null ? null : \Closure::fromCallable($logger);
    }

    /**
     * Genera una clave de idempotencia (UUID v4).
     *
     * @return string Clave aleatoria.
     */
    public static function newIdempotencyKey(): string
    {
        $bytes = random_bytes(16);
        $bytes[6] = chr((ord($bytes[6]) & 0x0f) | 0x40);
        $bytes[8] = chr((ord($bytes[8]) & 0x3f) | 0x80);

        return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
    }

    /**
     * Envía una petición y devuelve la respuesta exitosa (2xx).
     *
     * @param string                      $method  Método HTTP.
     * @param string                      $path    Ruta que empieza con `/`.
     * @param array<string, mixed>        $query   Parámetros de query; los nulos se omiten.
     * @param array<string, string>       $headers Encabezados adicionales.
     * @param string|StreamInterface|null $body    Cuerpo de la petición.
     *
     * @return ResponseInterface Respuesta 2xx.
     *
     * @throws SigixoApiException Si la API responde con error o no hay conexión tras los reintentos.
     */
    public function request(
        string $method,
        string $path,
        array $query = [],
        array $headers = [],
        string|StreamInterface|null $body = null,
    ): ResponseInterface {
        $query = array_filter($query, static fn ($value): bool => $value !== null);
        $uri = $this->baseUrl . $path;
        if ($query !== []) {
            $uri .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }

        $retries = $body instanceof StreamInterface && !$body->isSeekable() ? 0 : $this->maxRetries;

        for ($attempt = 0;; $attempt++) {
            $request = $this->requests->createRequest($method, $uri)
                ->withHeader('Authorization', 'Bearer ' . $this->token)
                ->withHeader('User-Agent', $this->userAgent);
            foreach ($headers as $name => $value) {
                $request = $request->withHeader($name, $value);
            }
            if ($body !== null) {
                if ($body instanceof StreamInterface) {
                    if ($body->isSeekable()) {
                        $body->rewind();
                    }
                    $request = $request->withBody($body);
                } else {
                    $request = $request->withBody($this->streams->createStream($body));
                }
            }

            try {
                $response = $this->client->sendRequest($request);
            } catch (ClientExceptionInterface $error) {
                if ($attempt >= $retries) {
                    throw new SigixoApiException(
                        'No se pudo comunicar con la API.',
                        0,
                        retryable: true,
                        previous: $error,
                    );
                }
                $this->retryAfterDelay($method, $path, 0, $attempt, null);
                continue;
            }

            $status = $response->getStatusCode();
            if ($status >= 200 && $status < 300) {
                return $response;
            }

            $retryAfter = $response->getHeaderLine('Retry-After');
            $tooLong = ctype_digit($retryAfter) && (int) $retryAfter * 1000 > self::MAX_RETRY_DELAY_MS;
            if (($status === 429 || $status >= 500) && $attempt < $retries && !$tooLong) {
                $this->retryAfterDelay($method, $path, $status, $attempt, $response->getHeaderLine('Retry-After'));
                continue;
            }

            throw SigixoApiException::fromResponse(
                $status,
                (string) $response->getBody(),
                $response->getHeaderLine('Content-Type'),
            );
        }
    }

    /**
     * Envía una petición y decodifica la respuesta JSON.
     *
     * @param string                      $method  Método HTTP.
     * @param string                      $path    Ruta que empieza con `/`.
     * @param array<string, mixed>        $query   Parámetros de query.
     * @param array<string, string>       $headers Encabezados adicionales.
     * @param string|StreamInterface|null $body    Cuerpo de la petición.
     *
     * @return array<mixed> Cuerpo decodificado.
     *
     * @throws SigixoApiException Si la API responde con error o el cuerpo no es JSON.
     */
    public function json(
        string $method,
        string $path,
        array $query = [],
        array $headers = [],
        string|StreamInterface|null $body = null,
    ): array {
        $response = $this->request($method, $path, $query, $headers, $body);
        try {
            $decoded = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new SigixoApiException(
                'La respuesta de la API no es JSON válido.',
                $response->getStatusCode(),
                previous: $error,
            );
        }

        if (!is_array($decoded)) {
            throw new SigixoApiException('La respuesta de la API no es JSON válido.', $response->getStatusCode());
        }

        return $decoded;
    }

    /**
     * Envía una petición GET y devuelve el archivo de la respuesta.
     *
     * @param string               $path  Ruta que empieza con `/`.
     * @param array<string, mixed> $query Parámetros de query.
     *
     * @return FileResult Tipo de contenido y stream.
     *
     * @throws SigixoApiException Si la API responde con error.
     */
    public function file(string $path, array $query = []): FileResult
    {
        $response = $this->request('GET', $path, $query);

        return new FileResult($response->getHeaderLine('Content-Type'), $response->getBody());
    }

    private function retryAfterDelay(string $method, string $path, int $status, int $attempt, ?string $retryAfter): void
    {
        $delayMs = $this->delayMs($attempt, $retryAfter);
        if ($this->logger !== null) {
            ($this->logger)('Reintentando la petición a la API.', [
                'method' => $method,
                'path' => $path,
                'status' => $status,
                'attempt' => $attempt + 1,
                'delayMs' => $delayMs,
            ]);
        }

        if ($delayMs > 0) {
            usleep($delayMs * 1000);
        }
    }

    private function delayMs(int $attempt, ?string $retryAfter): int
    {
        if ($retryAfter !== null && ctype_digit($retryAfter)) {
            return (int) $retryAfter * 1000;
        }

        // El exponente se acota para que la cuenta no pase a float antes del tope.
        return (int) min(self::MAX_RETRY_DELAY_MS, $this->retryBaseDelayMs * 2 ** min($attempt, 20));
    }
}
