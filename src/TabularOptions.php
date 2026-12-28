<?php

declare(strict_types=1);

namespace Sigixo\Client;

/**
 * Cómo se lee un archivo en filas: un CSV, una tabla DBF o una planilla de Excel (XLSX).
 *
 * Todas las opciones se pueden omitir; las que empiezan con `csv` son solo para un CSV.
 */
final class TabularOptions
{
    /**
     * @param string|null $rowName      Nombre del elemento de cada fila; por defecto, `item`.
     * @param string|null $encoding     Codificación de los textos, por ejemplo `windows-1252` o `850`; por defecto, la del archivo. No vale para un XLSX.
     * @param string|null $csvSeparator Separador de columnas del CSV: un carácter o `tab`; por defecto se deduce.
     * @param bool|null   $csvHeaders   Si la primera fila del CSV tiene los nombres de las columnas; por defecto, sí.
     * @param string|null $csvNumbers   Columnas del CSV con números, separadas por comas; por defecto, ninguna.
     * @param string|null $csvDecimal   Separador decimal de esas columnas: `comma` o `point`; por defecto, `comma` si el separador es `;` y si no, `point`.
     * @param string|null $sheet        Hoja del XLSX, por nombre o por posición desde 1; por defecto, la primera. Es solo para un XLSX.
     */
    public function __construct(
        public readonly ?string $rowName = null,
        public readonly ?string $encoding = null,
        public readonly ?string $csvSeparator = null,
        public readonly ?bool $csvHeaders = null,
        public readonly ?string $csvNumbers = null,
        public readonly ?string $csvDecimal = null,
        public readonly ?string $sheet = null,
    ) {
    }

    /**
     * Arma los parámetros de la petición.
     *
     * @return array<string, string|null> Las opciones con los nombres de la API; las que faltan van en nulo.
     */
    public function toQuery(): array
    {
        return [
            'rowName' => $this->rowName,
            'encoding' => $this->encoding,
            'csvSeparator' => $this->csvSeparator,
            // http_build_query pasa los booleanos a 1 y 0, que la API no admite.
            'csvHeaders' => $this->csvHeaders === null ? null : ($this->csvHeaders ? 'true' : 'false'),
            'csvNumbers' => $this->csvNumbers,
            'csvDecimal' => $this->csvDecimal,
            'sheet' => $this->sheet,
        ];
    }
}
