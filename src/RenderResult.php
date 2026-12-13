<?php

declare(strict_types=1);

namespace Sigixo\Client;

use Psr\Http\Message\StreamInterface;

/**
 * Resultado de una generación síncrona: el archivo y el trabajo que lo produjo.
 */
final class RenderResult extends FileResult
{
    /**
     * @param string          $jobId       Identificador del trabajo (`X-Sigixo-Job-Id`).
     * @param string          $contentType Tipo de contenido del archivo.
     * @param StreamInterface $stream      Contenido como stream PSR-7.
     */
    public function __construct(
        public readonly string $jobId,
        string $contentType,
        StreamInterface $stream,
    ) {
        parent::__construct($contentType, $stream);
    }
}
