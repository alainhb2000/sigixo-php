<?php

declare(strict_types=1);

namespace Sigixo\Client;

use Psr\Http\Message\StreamInterface;

/**
 * Archivo devuelto por la API (salida de un trabajo, consolidado de un lote o render).
 */
class FileResult
{
    /**
     * @param string          $contentType Tipo de contenido del archivo.
     * @param StreamInterface $stream      Contenido como stream PSR-7.
     */
    public function __construct(
        public readonly string $contentType,
        public readonly StreamInterface $stream,
    ) {
    }

    /**
     * Lee todo el contenido en memoria.
     *
     * @return string Bytes del archivo.
     */
    public function contents(): string
    {
        if ($this->stream->isSeekable()) {
            $this->stream->rewind();
        }

        return $this->stream->getContents();
    }
}
