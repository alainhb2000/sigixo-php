# sigixo/client (PHP)

[English](#english) · [Español](#español)

## English

PHP SDK for the [Sigixo](https://sigixo.com) public API v1 ([OpenAPI contract](https://sigixo.com/api/v1/openapi.json)). MIT license. Requires PHP 8.1 or later.

### Installation

```bash
composer require sigixo/client
```

It uses Guzzle by default and needs no configuration. To use the HTTP client your company already has, inject any PSR-18 client and PSR-17 factories (see below).

### Quick start

```php
use Sigixo\Client\Client;

$sigixo = new Client(baseUrl: 'https://sigixo.com', token: 'sxk_...');

// Render and get the file in the same response (up to 2 MB, 25 s)
$render = $sigixo->render(file_get_contents('document.xml'), 'application/xml', 'pdf');
file_put_contents('document.pdf', $render->contents());   // or $render->stream (PSR-7)
echo $render->jobId;

// Submit and follow the job
$job = $sigixo->documents()->submit($xml, 'application/xml', templateId: '...');
$final = $sigixo->jobs()->waitForCompletion($job['jobId'], timeoutSeconds: 120, pollIntervalMs: 1000);
$result = $sigixo->jobs()->result($job['jobId']);
$file = $sigixo->jobs()->download($job['jobId'], $result['outputs'][0]['ruleId'], $result['outputs'][0]['index']);
// $file->stream is a StreamInterface; $file->contents() reads it whole
```

### Operations

| Area | Methods |
|---|---|
| Root | `render($content, $contentType, $format = null, $templateId = null, $idempotencyKey = null, $ruleId = null)`, `renderRules()` |
| `documents()` | `submit` |
| `jobs()` | `get`, `list`, `result`, `download`, `waitForCompletion` |
| `templates()` | `list`, `versions` |
| `usage()` | `get` |
| `batches()` | `create`, `get`, `items`, `retryFailed` |
| `WebhookSignature` | `verify`, `verifyFile` |

JSON responses are returned as associative arrays with the API's `camelCase` names. `render` and `jobs()->download` return an object with `contentType`, `stream` (PSR-7) and `contents()`; `render` adds `jobId`.

#### Batches

```php
$batch = $sigixo->batches()->create('zip', file_get_contents('batch.zip'));
$sigixo->batches()->create('files', files: [
    ['filename' => 'a.xml', 'content' => $xmlA],
    ['filename' => 'b.xml', 'content' => fopen('b.xml', 'r')],
]);

$status = $sigixo->batches()->get($batch['batchId']);
$failed = $sigixo->batches()->items($batch['batchId'], status: 'failed');
$sigixo->batches()->retryFailed($batch['batchId']);
```

#### Webhooks

```php
use Sigixo\Client\WebhookSignature;

$body = file_get_contents('php://input');
$valid = WebhookSignature::verify(
    $secret,
    $body,
    $_SERVER['HTTP_X_SIGIXO_SIGNATURE'] ?? '',
    toleranceSeconds: 300,
);
```

Use the raw body, without decoding and re-encoding it. The comparison runs in constant time.

For files that Sigixo delivers over HTTP, verify the `v2` signature (which also covers the job, the idempotency key and the file name):

```php
$valid = WebhookSignature::verifyFile(
    $secret,
    $body,
    $_SERVER['HTTP_X_SIGIXO_SIGNATURE'] ?? '',
    $_SERVER['HTTP_X_SIGIXO_JOB'] ?? '',
    $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '',
    $fileName, // from Content-Disposition (filename*), already decoded
);
```

### Client options

| Option | Default | Description |
|---|---|---|
| `baseUrl`, `token` | required | API address and `sxk_...` token. |
| `timeout` | `30.0` | Seconds per request (only with the default client). |
| `maxRetries` | `2` | Retries on `429`, `5xx` and network errors. |
| `retryBaseDelayMs` | `500` | Base wait of the exponential backoff, which reaches at most 60 s per wait; `Retry-After` (seconds) takes precedence. |
| `httpClient` | Guzzle | Any `Psr\Http\Client\ClientInterface`. |
| `requestFactory`, `streamFactory` | `GuzzleHttp\Psr7\HttpFactory` | PSR-17 factories. |
| `userAgent` | `sigixo-php/0.1.0` | `User-Agent` header. |
| `logger` | none | `callable(string $message, array $context)`; called on every retry. It never receives the token or document content. |

`documents()->submit`, `render` and `batches()->create` send a random `Idempotency-Key` (UUID v4) if `idempotencyKey` is not passed. Retries reuse the same key. Other `4xx` are not retried.

### Errors

Every error response throws `Sigixo\Client\SigixoApiException` with `statusCode`, `errorCode` (the `code` from the error catalog; it isn't called `code` because `Exception::$code` already exists), `stage`, `detail`, `path`, `retryable`, `jobId`, `batchId`, `correlationId` and the message in `getMessage()`. If the body is not `problem+json`, only `statusCode` is set. A network failure after exhausting the retries throws the same exception with `statusCode = 0` and `retryable = true`.

```php
try {
    $sigixo->render($xml, 'application/xml');
} catch (SigixoApiException $e) {
    if ($e->errorCode === 'SX-JOB-008') {
        $sigixo->jobs()->waitForCompletion($e->jobId);   // the job is still running
    }
}
```

`waitForCompletion` throws `SigixoTimeoutException` (with `jobId`) when the time runs out.

### Tests

```bash
composer install
vendor/bin/phpunit
```

`tests/ContractTest.php` runs `../contract-tests/scenarios.json` with a fake PSR-18 client; it needs no server.

## Español

SDK de PHP para la API pública v1 de [Sigixo](https://sigixo.com) ([contrato OpenAPI](https://sigixo.com/api/v1/openapi.json)). Licencia MIT. Requiere PHP 8.1 o superior.

### Instalación

```bash
composer require sigixo/client
```

Usa Guzzle por defecto y no necesita configuración. Para usar el cliente HTTP que ya tenga la empresa, se inyecta cualquier cliente PSR-18 y fábricas PSR-17 (ver más abajo).

### Inicio rápido

```php
use Sigixo\Client\Client;

$sigixo = new Client(baseUrl: 'https://sigixo.com', token: 'sxk_...');

// Generar y esperar el archivo en la misma respuesta (hasta 2 MB, 25 s)
$render = $sigixo->render(file_get_contents('documento.xml'), 'application/xml', 'pdf');
file_put_contents('documento.pdf', $render->contents());   // o $render->stream (PSR-7)
echo $render->jobId;

// Enviar y seguir el trabajo
$job = $sigixo->documents()->submit($xml, 'application/xml', templateId: '...');
$final = $sigixo->jobs()->waitForCompletion($job['jobId'], timeoutSeconds: 120, pollIntervalMs: 1000);
$result = $sigixo->jobs()->result($job['jobId']);
$file = $sigixo->jobs()->download($job['jobId'], $result['outputs'][0]['ruleId'], $result['outputs'][0]['index']);
// $file->stream es un StreamInterface; $file->contents() lo lee entero
```

### Operaciones

| Área | Métodos |
|---|---|
| Raíz | `render($content, $contentType, $format = null, $templateId = null, $idempotencyKey = null, $ruleId = null)`, `renderRules()` |
| `documents()` | `submit` |
| `jobs()` | `get`, `list`, `result`, `download`, `waitForCompletion` |
| `templates()` | `list`, `versions` |
| `usage()` | `get` |
| `batches()` | `create`, `get`, `items`, `retryFailed` |
| `WebhookSignature` | `verify`, `verifyFile` |

Las respuestas JSON se devuelven como arrays asociativos con los nombres `camelCase` de la API. `render` y `jobs()->download` devuelven un objeto con `contentType`, `stream` (PSR-7) y `contents()`; `render` agrega `jobId`.

#### Lotes

```php
$batch = $sigixo->batches()->create('zip', file_get_contents('lote.zip'));
$sigixo->batches()->create('files', files: [
    ['filename' => 'a.xml', 'content' => $xmlA],
    ['filename' => 'b.xml', 'content' => fopen('b.xml', 'r')],
]);

$status = $sigixo->batches()->get($batch['batchId']);
$failed = $sigixo->batches()->items($batch['batchId'], status: 'failed');
$sigixo->batches()->retryFailed($batch['batchId']);
```

#### Webhooks

```php
use Sigixo\Client\WebhookSignature;

$body = file_get_contents('php://input');
$valid = WebhookSignature::verify(
    $secret,
    $body,
    $_SERVER['HTTP_X_SIGIXO_SIGNATURE'] ?? '',
    toleranceSeconds: 300,
);
```

Usa el cuerpo crudo, sin decodificar y volver a codificar. La comparación es en tiempo constante.

Para los archivos que Sigixo entrega por HTTP, verifica la firma `v2` (cubre también trabajo, clave de idempotencia y nombre del archivo):

```php
$valid = WebhookSignature::verifyFile(
    $secret,
    $body,
    $_SERVER['HTTP_X_SIGIXO_SIGNATURE'] ?? '',
    $_SERVER['HTTP_X_SIGIXO_JOB'] ?? '',
    $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? '',
    $fileName, // de Content-Disposition (filename*), ya decodificado
);
```

### Opciones del cliente

| Opción | Por defecto | Descripción |
|---|---|---|
| `baseUrl`, `token` | obligatorios | Dirección de la API y token `sxk_...`. |
| `timeout` | `30.0` | Segundos por petición (solo con el cliente por defecto). |
| `maxRetries` | `2` | Reintentos ante `429`, `5xx` y errores de red. |
| `retryBaseDelayMs` | `500` | Espera base del retroceso exponencial, que llega a 60 s por espera como máximo; `Retry-After` (segundos) tiene prioridad. |
| `httpClient` | Guzzle | Cualquier `Psr\Http\Client\ClientInterface`. |
| `requestFactory`, `streamFactory` | `GuzzleHttp\Psr7\HttpFactory` | Fábricas PSR-17. |
| `userAgent` | `sigixo-php/0.1.0` | Encabezado `User-Agent`. |
| `logger` | ninguno | `callable(string $message, array $context)`; se llama en cada reintento. Nunca recibe el token ni contenido de documentos. |

`documents()->submit`, `render` y `batches()->create` envían un `Idempotency-Key` aleatorio (UUID v4) si no se pasa `idempotencyKey`. Los reintentos reutilizan la misma clave. Los demás `4xx` no se reintentan.

### Errores

Toda respuesta de error lanza `Sigixo\Client\SigixoApiException` con `statusCode`, `errorCode` (el `code` del catálogo de errores; no se llama `code` porque `Exception::$code` ya existe), `stage`, `detail`, `path`, `retryable`, `jobId`, `batchId`, `correlationId` y el mensaje en `getMessage()`. Si el cuerpo no es `problem+json`, solo viene `statusCode`. Un fallo de red tras agotar los reintentos lanza la misma excepción con `statusCode = 0` y `retryable = true`.

```php
try {
    $sigixo->render($xml, 'application/xml');
} catch (SigixoApiException $e) {
    if ($e->errorCode === 'SX-JOB-008') {
        $sigixo->jobs()->waitForCompletion($e->jobId);   // el trabajo sigue en marcha
    }
}
```

`waitForCompletion` lanza `SigixoTimeoutException` (con `jobId`) si se agota el tiempo.

### Pruebas

```bash
composer install
vendor/bin/phpunit
```

`tests/ContractTest.php` ejecuta `../contract-tests/scenarios.json` con un cliente PSR-18 de mentira; no necesita servidor.
