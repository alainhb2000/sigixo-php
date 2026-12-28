<img src="https://sigixo.com/logo.png" alt="Sigixo" width="64" height="64">

# sigixo/client (PHP)

[English](#english) · [Español](#español)

## English

PHP client for the [Sigixo](https://sigixo.com) API: send your data and get back a PDF, HTML, PNG, CSV, XLSX or ODS made with your own template. For PHP 8.1 or later.

### Before you start

In the [Sigixo portal](https://sigixo.com) you need:

- **A published template and an active rule that uses it.** The rule decides which template and format each document gets.
- **An API token**, in **API tokens › Create token**, with the permissions **Submit documents** and **Read jobs**. It is shown only once.

To try it out, turn on **Test token (sandbox)** when you create the token. Its documents are generated the same way, but they do not use your quota and are not delivered to anyone.

### Install

```bash
composer require sigixo/client
```

Keep the token in the `SIGIXO_TOKEN` environment variable, not in your code.

### Your first document

`document.xml` is a file that your template can read. The sample you designed it with will do.

```php
<?php

require 'vendor/autoload.php';

use Sigixo\Client\Client;

$sigixo = new Client(baseUrl: 'https://sigixo.com', token: getenv('SIGIXO_TOKEN'));

$xml = file_get_contents('document.xml');
$pdf = $sigixo->render($xml, 'application/xml', 'pdf');
$bytes = file_put_contents('document.pdf', $pdf->contents());
echo "document.pdf, $bytes bytes, job $pdf->jobId\n";
```

```text
document.pdf, 48213 bytes, job 7c9e6679-7425-40de-944b-e07fc1f90ae7
```

This way the file comes back in the same call. It takes documents of up to 2 MB and waits up to 25 seconds. For JSON, use `application/json`.

### Without waiting

For large documents or many at once, send the document and pick up the result later. Your rules also deliver it to your destinations.

```php
$sent = $sigixo->documents()->submit($xml, 'application/xml');
$job = $sigixo->jobs()->waitForCompletion($sent['jobId']);
echo "status {$job['status']}\n";

if ($job['status'] === 1 || $job['status'] === 4) {
    throw new RuntimeException("{$job['errorCode']}: {$job['errorDetail']}");
}

$result = $sigixo->jobs()->result($sent['jobId']);
foreach ($result['outputs'] as $output) {
    $file = $sigixo->jobs()->download($sent['jobId'], $output['ruleId'], $output['index']);
    file_put_contents("{$output['ruleId']}-{$output['index']}.{$output['format']}", $file->contents());
}
```

```text
status 3
```

`waitForCompletion` waits up to 5 minutes and then throws `SigixoTimeoutException`. Change it with `timeoutSeconds`. To avoid asking, use [webhooks](#webhooks).

### Job statuses

In code, `status` is the number.

| Number | Name | What it means |
|---|---|---|
| `0` | `Received` | Arrived and waiting to be checked |
| `1` | `Rejected` | **Final.** It did not pass validation: see the error code |
| `2` | `Queued` | About to be generated |
| `3` | `Generated` | **Final.** The files are ready to download. If there are destinations, delivery goes on |
| `4` | `Failed` | **Final.** It could not be generated: see the error code |
| `5` | `Delivered` | **Final.** It reached all its destinations |
| `6` | `PartiallyDelivered` | **Final.** Some destination failed |
| `7` | `Waiting` | Its source processes one document at a time |

### What you can do

| To | Use |
|---|---|
| Generate and get the file in the same call | `render` |
| The same, as a stream | `render` with `stream` |
| Send without waiting | `documents()->submit` |
| Wait for a job to finish | `jobs()->waitForCompletion` |
| Read one job or list them | `jobs()->get`, `jobs()->list` |
| See the files of a job and download them | `jobs()->result`, `jobs()->download` |
| Send many documents together | `batches()->create`, `get`, `items`, `retryFailed` |
| See your templates and their versions | `templates()->list`, `templates()->versions` |
| See your quota and what you have used | `usage()->get` |
| List the rules this token can ask for by id | `renderRules` |
| Check that a notice or a file comes from Sigixo | `WebhookSignature::verify`, `WebhookSignature::verifyFile` |

JSON answers are associative arrays with the names of the API, in `camelCase`. Files come with `contentType`, `stream` (PSR-7) and `contents()`, which reads them whole.

### Many documents at once

A batch takes a ZIP with one document per file. You can also send several files without a ZIP.

```php
$batch = $sigixo->batches()->create('zip', file_get_contents('documents.zip'));
$status = $sigixo->batches()->get($batch['batchId']);

// Once the batch finishes, send again only the ones that failed
$sigixo->batches()->retryFailed($batch['batchId']);
```

### CSV, DBF, Excel and other files

You always say what you are sending: the type is never guessed.

| File | Type |
|---|---|
| XML | `application/xml` |
| JSON | `application/json` |
| CSV | `text/csv` |
| DBF table | `application/vnd.dbf` |
| Excel spreadsheet (`.xlsx`) | `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` |
| Signed XML (`.p7m`) | `application/pkcs7-mime` |
| Factur-X or ZUGFeRD PDF | `application/pdf` |

From a `.p7m` or a PDF, Sigixo takes the XML inside **without checking the signature**. A CSV, a DBF table or an Excel spreadsheet becomes one document with all its rows, or one per value of a column:

```php
use Sigixo\Client\TabularOptions;

// One document with the whole file
$sigixo->documents()->submit(
    file_get_contents('sales.csv'),
    'text/csv',
    tabular: new TabularOptions(csvSeparator: ';', csvNumbers: 'total', csvDecimal: 'comma'),
);

// One document per order number
$sigixo->batches()->create(
    'dbf',
    file_get_contents('orders.dbf'),
    groupBy: 'number',
    tabular: new TabularOptions(encoding: '850'),
);

// The same with an Excel spreadsheet, from the sheet you choose
$sigixo->batches()->create(
    'xlsx',
    file_get_contents('orders.xlsx'),
    groupBy: 'number',
    tabular: new TabularOptions(sheet: 'Orders'),
);
```

| Option | For | What it is | If you leave it out |
|---|---|---|---|
| `groupBy` | CSV, DBF and Excel | Column that separates the documents. Required in a batch, not allowed outside one | none |
| `rowName` | CSV, DBF and Excel | Name of each row in the data | `item` |
| `encoding` | CSV and DBF | How accents are written, such as `windows-1252` or `850` | from the file |
| `csvSeparator` | CSV | One character, or `tab` | from the first line |
| `csvHeaders` | CSV | Whether the first row has the column names | `true` |
| `csvNumbers` | CSV | Columns with numbers, separated by commas | none |
| `csvDecimal` | CSV | `comma` or `point` | `comma` if the separator is `;`, otherwise `point` |
| `sheet` | Excel | Sheet to read, by name or by position from 1 | the first one |

### Webhooks

Sigixo can call your system when a document or a batch finishes. Add the address in the portal, in **Webhooks**, and keep the secret it shows you.

| Notice | When |
|---|---|
| `job.completed` | A document was generated |
| `job.failed` | A document could not be generated |
| `job.rejected` | A document did not pass validation |
| `batch.completed` | A batch finished |

Check the signature against the body exactly as it arrived, before parsing it:

```php
use Sigixo\Client\WebhookSignature;

$valid = WebhookSignature::verify(
    getenv('SIGIXO_WEBHOOK_SECRET'),
    file_get_contents('php://input'),
    $_SERVER['HTTP_X_SIGIXO_SIGNATURE'] ?? '',
);
http_response_code($valid ? 200 : 401);
```

- A notice more than 5 minutes old does not pass.
- `X-Sigixo-Delivery` identifies the notice: use it to ignore one that arrives twice.
- A notice never carries the content of the document.

The files that Sigixo delivers to an HTTP destination of yours carry another signature. Check it with `WebhookSignature::verifyFile`, the secret of the destination, the `X-Sigixo-Job` and `Idempotency-Key` headers and the file name from `Content-Disposition`, already decoded.

### Errors

Every error answer from the API throws `SigixoApiException`, with `statusCode`, `errorCode`, `stage`, `detail`, `path`, `retryable`, `jobId`, `batchId`, `correlationId` and `getMessage()`. If the network failed and there was no answer, `statusCode` is `0`. Errors never include values from your documents.

```php
use Sigixo\Client\SigixoApiException;

try {
    $sigixo->documents()->submit($xml, 'application/xml');
} catch (SigixoApiException $e) {
    echo "$e->errorCode: $e->detail (job $e->jobId)\n";
}
```

The most common ones:

| Code | HTTP | What happened | What to do |
|---|---|---|---|
| `SX-AUTH-001` | 401 | The token is missing, wrong or expired | Create or rotate the token |
| `SX-AUTH-002` | 401 | The token was revoked | Create another one |
| `SX-AUTH-003` | 403 | The token lacks a permission | Add it in the portal |
| `SX-AUTH-004` | 403 | This IP is not allowed | Add it to the token |
| `SX-QUOTA-001` | 402 | The quota of your plan ran out | Wait for the next period or change plans |
| `SX-QUOTA-002` | 429 | Too many requests in a row | Nothing: the SDK waits and retries |
| `SX-INPUT-001` | 422 | The content is not XML or JSON | Check the file and its type |
| `SX-INPUT-005` | 413 | The document is too big | Over 2 MB, send it without waiting |
| `SX-INPUT-009` | 422 | The CSV has an invalid row | Look at the line and column in `detail` |
| `SX-INPUT-010` | 400 | An option is not valid | `path` says which one |
| `SX-INPUT-012` | 422 | The DBF table is not valid | Look at the record and column in `detail` |
| `SX-INPUT-013` | 422 | The Excel spreadsheet is not valid | Look at the sheet and cell in `detail` |
| `SX-JOB-008` | 408 | It did not finish within 25 seconds | The job goes on: wait for it with `jobId` |
| `SX-JOB-009` | 400 | No rule produced that format | Check the rule and its format in the portal |

### Options

| Option | Default | What it is |
|---|---|---|
| `baseUrl` | required | Address of the API |
| `token` | required | API token, `sxk_...` |
| `timeout` | 30.0 | Seconds for each attempt, only with the default HTTP client |
| `maxRetries` | 2 | Retries on `429`, `5xx` and network errors |
| `retryBaseDelayMs` | 500 | First wait between retries. It doubles each time, up to 60 s |
| `httpClient` | Guzzle | Any PSR-18 client |
| `requestFactory`, `streamFactory` | Guzzle | PSR-17 factories |
| `userAgent` | package and version | Value of `User-Agent` |
| `logger` | none | `callable(string $message, array $context)`. Called on every retry |

- **Retries do not duplicate documents.** Each send carries an `Idempotency-Key`, and retries repeat it. To use your own, pass `idempotencyKey`. The exception is a rule asked for by its id: each call generates a new document.
- If the answer carries `Retry-After`, the SDK waits that long. Other `4xx` errors are not retried.
- The log never receives the token or the content of the documents.

### More

- [OpenAPI specification](https://sigixo.com/api/v1/openapi.json), with every operation and its fields
- Something not working? Write to us from **Report a problem** in the portal, with the code and the job id
- MIT license

## Español

Cliente PHP para la API de [Sigixo](https://sigixo.com): envías tus datos y recibes un PDF, HTML, PNG, CSV, XLSX u ODS hecho con tu propia plantilla. Para PHP 8.1 o posterior.

### Antes de empezar

En el [portal de Sigixo](https://sigixo.com) necesitas:

- **Una plantilla publicada y una regla activa que la use.** La regla decide qué plantilla y qué formato lleva cada documento.
- **Un token de API**, en **Tokens de API › Crear token**, con los permisos **Enviar documentos** y **Consultar trabajos**. Se muestra una sola vez.

Para probar, activa **Token de pruebas (sandbox)** al crear el token. Sus documentos se generan igual, pero no gastan tu cuota ni se entregan a nadie.

### Instalación

```bash
composer require sigixo/client
```

Guarda el token en la variable de entorno `SIGIXO_TOKEN`, no en el código.

### Tu primer documento

`document.xml` es un archivo que tu plantilla sabe leer. Sirve el ejemplo con el que la diseñaste.

```php
<?php

require 'vendor/autoload.php';

use Sigixo\Client\Client;

$sigixo = new Client(baseUrl: 'https://sigixo.com', token: getenv('SIGIXO_TOKEN'));

$xml = file_get_contents('document.xml');
$pdf = $sigixo->render($xml, 'application/xml', 'pdf');
$bytes = file_put_contents('document.pdf', $pdf->contents());
echo "document.pdf, $bytes bytes, job $pdf->jobId\n";
```

```text
document.pdf, 48213 bytes, job 7c9e6679-7425-40de-944b-e07fc1f90ae7
```

Así el archivo vuelve en la misma llamada. Admite documentos de hasta 2 MB y espera hasta 25 segundos. Para JSON, usa `application/json`.

### Sin esperar

Para documentos grandes, o muchos a la vez, envía el documento y busca el resultado después. Tus reglas también lo entregan en tus destinos.

```php
$sent = $sigixo->documents()->submit($xml, 'application/xml');
$job = $sigixo->jobs()->waitForCompletion($sent['jobId']);
echo "status {$job['status']}\n";

if ($job['status'] === 1 || $job['status'] === 4) {
    throw new RuntimeException("{$job['errorCode']}: {$job['errorDetail']}");
}

$result = $sigixo->jobs()->result($sent['jobId']);
foreach ($result['outputs'] as $output) {
    $file = $sigixo->jobs()->download($sent['jobId'], $output['ruleId'], $output['index']);
    file_put_contents("{$output['ruleId']}-{$output['index']}.{$output['format']}", $file->contents());
}
```

```text
status 3
```

`waitForCompletion` espera hasta 5 minutos y después lanza `SigixoTimeoutException`. Se cambia con `timeoutSeconds`. Para no tener que consultar, usa [webhooks](#webhooks-1).

### Estados de un trabajo

En el código, `status` es el número.

| Número | Nombre | En el portal | Qué significa |
|---|---|---|---|
| `0` | `Received` | Recibido | Llegó y falta validarlo |
| `1` | `Rejected` | Rechazado | **Final.** No pasó la validación: mira el código de error |
| `2` | `Queued` | En cola | Está por generarse |
| `3` | `Generated` | Generado | **Final.** Los archivos se pueden descargar. Si hay destinos, la entrega continúa |
| `4` | `Failed` | Falló la generación | **Final.** No se pudo generar: mira el código de error |
| `5` | `Delivered` | Entregado | **Final.** Llegó a todos sus destinos |
| `6` | `PartiallyDelivered` | Entregado en parte | **Final.** Falló algún destino |
| `7` | `Waiting` | Esperando turno | Su fuente procesa de a un documento |

### Qué puedes hacer

| Para | Usa |
|---|---|
| Generar y recibir el archivo en la misma llamada | `render` |
| Lo mismo, como stream | `render` con `stream` |
| Enviar sin esperar | `documents()->submit` |
| Esperar a que termine un trabajo | `jobs()->waitForCompletion` |
| Consultar un trabajo o listarlos | `jobs()->get`, `jobs()->list` |
| Ver los archivos de un trabajo y descargarlos | `jobs()->result`, `jobs()->download` |
| Enviar muchos documentos juntos | `batches()->create`, `get`, `items`, `retryFailed` |
| Ver tus plantillas y sus versiones | `templates()->list`, `templates()->versions` |
| Ver tu cuota y lo consumido | `usage()->get` |
| Listar las reglas que este token puede pedir por su id | `renderRules` |
| Comprobar que un aviso o un archivo viene de Sigixo | `WebhookSignature::verify`, `WebhookSignature::verifyFile` |

Las respuestas JSON son arrays asociativos con los nombres de la API, en `camelCase`. Los archivos vienen con `contentType`, `stream` (PSR-7) y `contents()`, que los lee enteros.

### Muchos documentos a la vez

Un lote recibe un ZIP con un documento por archivo. También puedes enviar varios archivos sin ZIP.

```php
$batch = $sigixo->batches()->create('zip', file_get_contents('documents.zip'));
$status = $sigixo->batches()->get($batch['batchId']);

// Cuando el lote termina, vuelve a enviar solo los que fallaron
$sigixo->batches()->retryFailed($batch['batchId']);
```

### CSV, DBF, Excel y otros archivos

Siempre indicas qué estás enviando: el tipo nunca se adivina.

| Archivo | Tipo |
|---|---|
| XML | `application/xml` |
| JSON | `application/json` |
| CSV | `text/csv` |
| Tabla DBF | `application/vnd.dbf` |
| Planilla de Excel (`.xlsx`) | `application/vnd.openxmlformats-officedocument.spreadsheetml.sheet` |
| XML firmado (`.p7m`) | `application/pkcs7-mime` |
| PDF Factur-X o ZUGFeRD | `application/pdf` |

De un `.p7m` o un PDF, Sigixo toma el XML de adentro **sin comprobar la firma**. Un CSV, una tabla DBF o una planilla de Excel se convierte en un documento con todas sus filas, o en uno por cada valor de una columna:

```php
use Sigixo\Client\TabularOptions;

// Un documento con todo el archivo
$sigixo->documents()->submit(
    file_get_contents('sales.csv'),
    'text/csv',
    tabular: new TabularOptions(csvSeparator: ';', csvNumbers: 'total', csvDecimal: 'comma'),
);

// Un documento por cada número de pedido
$sigixo->batches()->create(
    'dbf',
    file_get_contents('orders.dbf'),
    groupBy: 'number',
    tabular: new TabularOptions(encoding: '850'),
);

// Lo mismo con una planilla de Excel, de la hoja que elijas
$sigixo->batches()->create(
    'xlsx',
    file_get_contents('orders.xlsx'),
    groupBy: 'number',
    tabular: new TabularOptions(sheet: 'Orders'),
);
```

| Opción | Para | Qué es | Si no la indicas |
|---|---|---|---|
| `groupBy` | CSV, DBF y Excel | Columna que separa los documentos. Obligatoria en un lote y no admitida fuera de él | ninguna |
| `rowName` | CSV, DBF y Excel | Nombre de cada fila en los datos | `item` |
| `encoding` | CSV y DBF | Cómo están escritos los acentos, por ejemplo `windows-1252` u `850` | la del archivo |
| `csvSeparator` | CSV | Un carácter, o `tab` | el de la primera línea |
| `csvHeaders` | CSV | Si la primera fila trae los nombres de las columnas | `true` |
| `csvNumbers` | CSV | Columnas con números, separadas por comas | ninguna |
| `csvDecimal` | CSV | `comma` o `point` | `comma` si el separador es `;`; si no, `point` |
| `sheet` | Excel | Hoja que se lee, por nombre o por posición desde 1 | la primera |

### Webhooks

Sigixo puede avisar a tu sistema cuando termina un documento o un lote. Agrega la dirección en el portal, en **Webhooks**, y guarda el secreto que te muestra.

| Aviso | Cuándo |
|---|---|
| `job.completed` | Un documento se generó |
| `job.failed` | Un documento no se pudo generar |
| `job.rejected` | Un documento no pasó la validación |
| `batch.completed` | Un lote terminó |

Comprueba la firma con el cuerpo tal como llegó, antes de interpretarlo:

```php
use Sigixo\Client\WebhookSignature;

$valid = WebhookSignature::verify(
    getenv('SIGIXO_WEBHOOK_SECRET'),
    file_get_contents('php://input'),
    $_SERVER['HTTP_X_SIGIXO_SIGNATURE'] ?? '',
);
http_response_code($valid ? 200 : 401);
```

- Un aviso con más de 5 minutos no pasa.
- `X-Sigixo-Delivery` identifica el aviso: úsalo para ignorar uno que llegue dos veces.
- Un aviso nunca lleva el contenido del documento.

Los archivos que Sigixo entrega en un destino HTTP tuyo llevan otra firma. Compruébala con `WebhookSignature::verifyFile`, el secreto del destino, los encabezados `X-Sigixo-Job` e `Idempotency-Key` y el nombre del archivo de `Content-Disposition`, ya decodificado.

### Errores

Toda respuesta de error de la API lanza `SigixoApiException`, con `statusCode`, `errorCode`, `stage`, `detail`, `path`, `retryable`, `jobId`, `batchId`, `correlationId` y `getMessage()`. Si falló la red y no hubo respuesta, `statusCode` es `0`. Los errores nunca incluyen valores de tus documentos.

```php
use Sigixo\Client\SigixoApiException;

try {
    $sigixo->documents()->submit($xml, 'application/xml');
} catch (SigixoApiException $e) {
    echo "$e->errorCode: $e->detail (job $e->jobId)\n";
}
```

Los más comunes:

| Código | HTTP | Qué pasó | Qué hacer |
|---|---|---|---|
| `SX-AUTH-001` | 401 | Falta el token, no es válido o venció | Crea o rota el token |
| `SX-AUTH-002` | 401 | El token fue revocado | Crea otro |
| `SX-AUTH-003` | 403 | Al token le falta un permiso | Agrégalo en el portal |
| `SX-AUTH-004` | 403 | Esta IP no está permitida | Agrégala al token |
| `SX-QUOTA-001` | 402 | Se agotó la cuota de tu plan | Espera al próximo período o cambia de plan |
| `SX-QUOTA-002` | 429 | Demasiadas peticiones seguidas | Nada: el SDK espera y reintenta |
| `SX-INPUT-001` | 422 | El contenido no es XML ni JSON | Revisa el archivo y su tipo |
| `SX-INPUT-005` | 413 | El documento es demasiado grande | Si pasa de 2 MB, envíalo sin esperar |
| `SX-INPUT-009` | 422 | El CSV tiene una fila no válida | Mira la línea y la columna en `detail` |
| `SX-INPUT-010` | 400 | Una opción no es válida | `path` dice cuál |
| `SX-INPUT-012` | 422 | La tabla DBF no es válida | Mira el registro y la columna en `detail` |
| `SX-INPUT-013` | 422 | La planilla de Excel no es válida | Mira la hoja y la celda en `detail` |
| `SX-JOB-008` | 408 | No terminó en 25 segundos | El trabajo sigue: espéralo con `jobId` |
| `SX-JOB-009` | 400 | Ninguna regla generó ese formato | Revisa la regla y su formato en el portal |

### Opciones

| Opción | Por defecto | Qué es |
|---|---|---|
| `baseUrl` | obligatoria | Dirección de la API |
| `token` | obligatorio | Token de API, `sxk_...` |
| `timeout` | 30.0 | Segundos de cada intento, solo con el cliente HTTP por defecto |
| `maxRetries` | 2 | Reintentos ante `429`, `5xx` y errores de red |
| `retryBaseDelayMs` | 500 | Primera espera entre reintentos. Se duplica cada vez, hasta 60 s |
| `httpClient` | Guzzle | Cualquier cliente PSR-18 |
| `requestFactory`, `streamFactory` | Guzzle | Fábricas PSR-17 |
| `userAgent` | paquete y versión | Valor de `User-Agent` |
| `logger` | ninguno | `callable(string $message, array $context)`. Se llama en cada reintento |

- **Los reintentos no duplican documentos.** Cada envío lleva una `Idempotency-Key` y los reintentos la repiten. Para usar la tuya, pasa `idempotencyKey`. La excepción es una regla pedida por su id: cada llamada genera un documento nuevo.
- Si la respuesta trae `Retry-After`, el SDK espera ese tiempo. Los demás errores `4xx` no se reintentan.
- El registro nunca recibe el token ni el contenido de los documentos.

### Más

- [Especificación OpenAPI](https://sigixo.com/api/v1/openapi.json), con todas las operaciones y sus campos
- ¿Algo no funciona? Escríbenos desde **Reportar un problema**, en el portal, con el código y el id del trabajo
- Licencia MIT
