<?php

declare(strict_types=1);

namespace Sigixo\Client;

/**
 * Verificación de la firma `X-Sigixo-Signature` de los webhooks.
 */
final class WebhookSignature
{
    /**
     * Comprueba la firma de un webhook en tiempo constante y rechaza marcas viejas.
     *
     * @param string   $secret           Secreto del webhook configurado en el portal.
     * @param string   $body             Cuerpo crudo recibido, sin reformatear.
     * @param string   $signatureHeader  Valor de `X-Sigixo-Signature` (`t=<unix>,v1=<hex>`).
     * @param int|null $now              Hora actual en segundos Unix; por defecto `time()`.
     * @param int      $toleranceSeconds Diferencia máxima admitida con la marca de la firma.
     *
     * @return bool `true` si la firma es válida y reciente.
     */
    public static function verify(
        string $secret,
        string $body,
        string $signatureHeader,
        ?int $now = null,
        int $toleranceSeconds = 300,
    ): bool {
        return self::check('v1', $secret, $body, $signatureHeader, $now, $toleranceSeconds, static fn (string $t): string => $t . '.');
    }

    /**
     * Comprueba la firma `v2` de la entrega de un archivo por HTTP: HMAC-SHA256 de `t.jobId.idempotencyKey.fileName.` y el cuerpo.
     * Un encabezado con solo `v1` no pasa esta verificación.
     *
     * @param string   $secret           Secreto de firma del destino.
     * @param string   $body             Archivo recibido, tal como llegó.
     * @param string   $signatureHeader  Valor de `X-Sigixo-Signature`.
     * @param string   $jobId            Valor de `X-Sigixo-Job`.
     * @param string   $idempotencyKey   Valor de `Idempotency-Key`.
     * @param string   $fileName         Nombre del archivo, ya decodificado de `Content-Disposition`.
     * @param int|null $now              Hora actual en segundos Unix; por defecto `time()`.
     * @param int      $toleranceSeconds Diferencia máxima admitida con la marca de la firma.
     *
     * @return bool `true` si la firma `v2` es válida y reciente.
     */
    public static function verifyFile(
        string $secret,
        string $body,
        string $signatureHeader,
        string $jobId,
        string $idempotencyKey,
        string $fileName,
        ?int $now = null,
        int $toleranceSeconds = 300,
    ): bool {
        return self::check(
            'v2',
            $secret,
            $body,
            $signatureHeader,
            $now,
            $toleranceSeconds,
            static fn (string $t): string => $t . '.' . $jobId . '.' . $idempotencyKey . '.' . $fileName . '.',
        );
    }

    private static function check(
        string $version,
        string $secret,
        string $body,
        string $signatureHeader,
        ?int $now,
        int $toleranceSeconds,
        callable $prefix,
    ): bool {
        if (trim($secret) === '') {
            return false;
        }

        $timestamp = null;
        $signatures = [];
        foreach (explode(',', $signatureHeader) as $part) {
            $pair = explode('=', trim($part), 2);
            if (count($pair) !== 2) {
                continue;
            }
            if ($pair[0] === 't') {
                $timestamp = $pair[1];
            } elseif ($pair[0] === $version) {
                $signatures[] = $pair[1];
            }
        }

        if ($timestamp === null || !ctype_digit($timestamp) || $signatures === []) {
            return false;
        }

        if (abs(($now ?? time()) - (int) $timestamp) > $toleranceSeconds) {
            return false;
        }

        $expected = hash_hmac('sha256', $prefix($timestamp) . $body, $secret);
        foreach ($signatures as $signature) {
            if (hash_equals($expected, strtolower($signature))) {
                return true;
            }
        }

        return false;
    }
}
