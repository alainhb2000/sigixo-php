# Changelog

[English](#english) · [Español](#español)

## English

### 0.1.2 (2026-12-28)

- Excel spreadsheets (`application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`) when sending, generating and in batches (`'xlsx'`), with `sheet` in `TabularOptions` to choose the sheet.

### 0.1.1 (2026-12-27)

- CSV files (`text/csv`) and DBF tables (`application/vnd.dbf`) when sending, generating and in batches, with their options in `TabularOptions` and, in batches, `groupBy`.
- README rewritten, with examples that work when copied.
- Works with Guzzle 8, the one that Laravel 13 brings, as well as with Guzzle 7.

### 0.1.0 (2026-12-12)

- First version: documents, `render`, jobs (with `waitForCompletion`), templates, usage and batches from a ZIP or several files.
- Automatic `Idempotency-Key`, retries that respect `Retry-After` and `SigixoApiException` errors.
- `WebhookSignature` checks the signature of notices and, with `verifyFile`, of delivered files.
- Guzzle by default, or any PSR-18 client.

## Español

### 0.1.2 (2026-12-28)

- Planillas de Excel (`application/vnd.openxmlformats-officedocument.spreadsheetml.sheet`) al enviar, al generar y en lotes (`'xlsx'`), con `sheet` en `TabularOptions` para elegir la hoja.

### 0.1.1 (2026-12-27)

- Archivos CSV (`text/csv`) y tablas DBF (`application/vnd.dbf`) al enviar, al generar y en lotes, con sus opciones en `TabularOptions` y, en los lotes, `groupBy`.
- README reescrito, con ejemplos que funcionan al copiarlos.
- Funciona con Guzzle 8, el que trae Laravel 13, además de Guzzle 7.

### 0.1.0 (2026-12-12)

- Primera versión: documentos, `render`, trabajos (con `waitForCompletion`), plantillas, consumo y lotes de un ZIP o de varios archivos.
- `Idempotency-Key` automática, reintentos que respetan `Retry-After` y errores `SigixoApiException`.
- `WebhookSignature` comprueba la firma de los avisos y, con `verifyFile`, la de los archivos entregados.
- Guzzle por defecto, o cualquier cliente PSR-18.
