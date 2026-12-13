<?php

declare(strict_types=1);

namespace Sigixo\Client;

/**
 * Error devuelto por la API (o fallo de red tras agotar los reintentos).
 *
 * Cuando el cuerpo es `application/problem+json` se completan los campos del
 * catálogo de errores; en otro caso solo `statusCode` (0 si no hubo respuesta).
 * El mensaje nunca incluye valores del documento enviado.
 */
final class SigixoApiException extends \RuntimeException
{
    /**
     * @param string      $message       Mensaje legible (título del problema).
     * @param int         $statusCode    Código HTTP; 0 si no hubo respuesta.
     * @param string|null $errorCode     Código del catálogo, por ejemplo `SX-INPUT-001`.
     * @param string|null $stage         Etapa donde falló (validation, quota, rendering...).
     * @param string|null $detail        Detalle: línea, columna o campo, nunca valores.
     * @param string|null $path          XPath del elemento que causó el error.
     * @param bool        $retryable     Indica si repetir la operación puede tener éxito.
     * @param string|null $jobId         Trabajo asociado, si corresponde.
     * @param string|null $batchId       Lote asociado, si corresponde.
     * @param string|null $correlationId Identificador para soporte.
     * @param \Throwable|null $previous  Causa original (por ejemplo, el error de red).
     */
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly ?string $errorCode = null,
        public readonly ?string $stage = null,
        public readonly ?string $detail = null,
        public readonly ?string $path = null,
        public readonly bool $retryable = false,
        public readonly ?string $jobId = null,
        public readonly ?string $batchId = null,
        public readonly ?string $correlationId = null,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }

    /**
     * Crea la excepción a partir de una respuesta de error de la API.
     *
     * @param int    $statusCode  Código HTTP de la respuesta.
     * @param string $body        Cuerpo crudo de la respuesta.
     * @param string $contentType Valor del encabezado Content-Type.
     */
    public static function fromResponse(int $statusCode, string $body, string $contentType): self
    {
        $problem = null;
        if (stripos($contentType, 'json') !== false) {
            $decoded = json_decode($body, true);
            $problem = is_array($decoded) ? $decoded : null;
        }

        $fallback = 'La API respondió con el estado HTTP ' . $statusCode . '.';
        if ($problem === null) {
            return new self($fallback, $statusCode);
        }

        $text = static fn (string $key): ?string => isset($problem[$key]) && is_scalar($problem[$key])
            ? (string) $problem[$key]
            : null;

        return new self(
            $text('title') ?? $text('message') ?? $fallback,
            $statusCode,
            $text('code'),
            $text('stage'),
            $text('detail'),
            $text('path'),
            ($problem['retryable'] ?? false) === true,
            $text('jobId'),
            $text('batchId'),
            $text('correlationId'),
        );
    }
}
