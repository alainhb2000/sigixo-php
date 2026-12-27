<?php

declare(strict_types=1);

namespace Sigixo\Client\Tests;

use Sigixo\Client\Client;
use Sigixo\Client\FileResult;
use Sigixo\Client\SigixoApiException;
use Sigixo\Client\RenderResult;
use Sigixo\Client\TabularOptions;
use Sigixo\Client\WebhookSignature;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

/**
 * Ejecuta los escenarios comunes de `sdks/contract-tests/scenarios.json` contra el SDK.
 */
final class ContractTest extends TestCase
{
    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function scenarios(): iterable
    {
        foreach (self::shared('scenarios.json') as $scenario) {
            yield $scenario['name'] => [$scenario];
        }
    }

    /**
     * Ejecuta seguidos los ejemplos del README, salvo el de webhooks, que necesita un servidor web.
     */
    public function testReadmeExamplesWork(): void
    {
        $guide = self::shared('readme.json');
        $readme = str_replace("\r\n", "\n", (string) file_get_contents(__DIR__ . '/../README.md'));
        [$english, $spanish] = array_map(static function (string $half): array {
            preg_match_all('/```php\n(.*?)```/s', $half, $blocks);

            return $blocks[1];
        }, explode("\n## Español\n", $readme));
        $withoutComments = static fn (array $blocks): string => (string) preg_replace('/^\/\/.*\n/m', '', implode('', $blocks));
        $this->assertSame($withoutComments($english), $withoutComments($spanish));

        $fake = new FakeHttpClient($this->steps($guide['exchanges']));
        $code = implode("\n", array_filter($english, static fn (string $block): bool => !str_contains($block, 'WebhookSignature')));
        $code = str_replace("getenv('SIGIXO_TOKEN')", "'sxk_test', httpClient: \$fake", $code, $replaced);
        $this->assertSame(1, $replaced);

        $folder = sys_get_temp_dir() . '/sigixo-readme-' . bin2hex(random_bytes(6));
        $previous = (string) getcwd();
        mkdir($folder . '/vendor', recursive: true);
        chdir($folder);
        try {
            foreach ($guide['files'] + ['vendor/autoload.php' => '', 'app.php' => $code] as $name => $content) {
                file_put_contents($name, $content);
            }
            ob_start();
            try {
                (static function () use ($fake): void {
                    require getcwd() . '/app.php';
                })();
            } finally {
                $output = (string) ob_get_clean();
            }
            $this->assertSame(implode("\n", $guide['output']), trim($output));
            $this->assertSame(0, $fake->remaining(), 'Quedaron intercambios sin consumir.');
            foreach ($guide['created'] as $name) {
                $this->assertFileExists($name);
            }
        } finally {
            foreach (array_merge(glob('vendor/*') ?: [], array_filter(glob('*') ?: [], 'is_file')) as $file) {
                unlink($file);
            }
            chdir($previous);
            rmdir($folder . '/vendor');
            rmdir($folder);
        }
    }

    /**
     * Lee un archivo común: en el repositorio público de Packagist va junto a la prueba; en el monorepo, en sdks/contract-tests.
     *
     * @return array<mixed>
     */
    private static function shared(string $name): array
    {
        $path = is_file(__DIR__ . '/' . $name) ? __DIR__ . '/' . $name : __DIR__ . '/../../contract-tests/' . $name;

        return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @param list<array<string, mixed>> $exchanges
     *
     * @return list<array{0: Response, 1: callable(RequestInterface): void}>
     */
    private function steps(array $exchanges): array
    {
        $steps = [];
        foreach ($exchanges as $exchange) {
            $expected = $exchange['request'];
            $steps[] = [
                $this->buildResponse($exchange['response']),
                function (RequestInterface $request) use ($expected): void {
                    $this->assertRequest($expected, $request);
                },
            ];
        }

        return $steps;
    }

    /**
     * @param array<string, mixed> $scenario
     */
    #[DataProvider('scenarios')]
    public function testScenario(array $scenario): void
    {
        $input = $scenario['input'] ?? [];

        if ($scenario['operation'] === 'webhooks.verify') {
            $actual = ['valid' => WebhookSignature::verify(
                $input['secret'],
                $input['body'],
                $this->resolveSignature($input),
                $input['now'],
                $input['toleranceSeconds'],
            )];
            $this->assertSubset($scenario['result'], $actual);

            return;
        }

        $fake = new FakeHttpClient($this->steps($scenario['exchanges']));

        $options = $scenario['client'] ?? [];
        $client = new Client(
            baseUrl: 'http://sigixo.test',
            token: $options['token'] ?? 'sxk_test',
            maxRetries: $options['maxRetries'] ?? 2,
            retryBaseDelayMs: 1,
            httpClient: $fake,
        );

        if (isset($scenario['error'])) {
            try {
                $this->execute($client, $scenario['operation'], $input);
                $this->fail('Se esperaba una SigixoApiException.');
            } catch (SigixoApiException $error) {
                $this->assertError($scenario['error'], $error);
            }
        } else {
            $this->assertSubset($scenario['result'], $this->execute($client, $scenario['operation'], $input));
        }

        $this->assertSame(0, $fake->remaining(), 'Quedaron intercambios sin consumir.');
    }

    /**
     * @param array<string, mixed> $input
     */
    private function execute(Client $client, string $operation, array $input): mixed
    {
        $content = isset($input['contentBase64']) ? base64_decode($input['contentBase64'], true) : ($input['content'] ?? null);

        $tabular = isset($input['tabular']) ? new TabularOptions(...$input['tabular']) : null;

        return match ($operation) {
            'documents.submit' => $client->documents()->submit(
                $content,
                $input['contentType'],
                $input['templateId'] ?? null,
                $input['idempotencyKey'] ?? null,
                $tabular,
            ),
            'render' => $this->describeFile($client->render(
                $content,
                $input['contentType'],
                $input['format'] ?? null,
                $input['templateId'] ?? null,
                ruleId: $input['ruleId'] ?? null,
                tabular: $tabular,
            )),
            'render.rules' => $client->renderRules(),
            'jobs.get' => $client->jobs()->get($input['jobId']),
            'jobs.list' => $client->jobs()->list(
                status: $input['status'] ?? null,
                cursor: $input['cursor'] ?? null,
                limit: $input['limit'] ?? null,
                order: $input['order'] ?? null,
            ),
            'jobs.result' => $client->jobs()->result($input['jobId']),
            'jobs.download' => $this->describeFile($client->jobs()->download($input['jobId'], $input['ruleId'], $input['index'])),
            'templates.list' => $client->templates()->list($input['page'] ?? null, $input['pageSize'] ?? null, $input['q'] ?? null),
            'templates.versions' => $client->templates()->versions($input['templateId']),
            'usage.get' => $client->usage()->get(),
            'batches.create' => $client->batches()->create(
                $input['kind'],
                $content,
                $input['templateId'] ?? null,
                groupBy: $input['groupBy'] ?? null,
                tabular: $tabular,
            ),
            'batches.get' => $client->batches()->get($input['batchId']),
            'batches.items' => $client->batches()->items(
                $input['batchId'],
                $input['status'] ?? null,
                $input['cursor'] ?? null,
                $input['limit'] ?? null,
            ),
            'batches.retry' => $client->batches()->retryFailed($input['batchId']),
            default => $this->fail('Operación sin mapear: ' . $operation),
        };
    }

    /**
     * @return array<string, string>
     */
    private function describeFile(FileResult $file): array
    {
        $described = ['contentType' => $file->contentType, 'contentBase64' => base64_encode($file->contents())];
        if ($file instanceof RenderResult) {
            $described['jobId'] = $file->jobId;
        }

        return $described;
    }

    /**
     * @param array<string, mixed> $input
     */
    private function resolveSignature(array $input): string
    {
        return (string) preg_replace_callback(
            '/@computed(?::([^,]*))?/',
            fn (array $match): string => hash_hmac(
                'sha256',
                ($this->timestampOf($input['signatureHeader'])) . '.' . $input['body'],
                $match[1] ?? $input['secret'],
            ),
            $input['signatureHeader'],
        );
    }

    private function timestampOf(string $header): string
    {
        preg_match('/t=(\d+)/', $header, $match);

        return $match[1] ?? '';
    }

    /**
     * @param array<string, mixed> $response
     */
    private function buildResponse(array $response): Response
    {
        $body = '';
        if (array_key_exists('body', $response)) {
            $body = json_encode($response['body'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } elseif (isset($response['bodyText'])) {
            $body = $response['bodyText'];
        } elseif (isset($response['bodyBase64'])) {
            $body = base64_decode($response['bodyBase64'], true);
        }

        return new Response($response['status'], $response['headers'] ?? [], $body);
    }

    /**
     * @param array<string, mixed> $expected
     */
    private function assertRequest(array $expected, RequestInterface $request): void
    {
        $this->assertSame($expected['method'], $request->getMethod());
        $this->assertSame($expected['path'], $request->getUri()->getPath());

        parse_str($request->getUri()->getQuery(), $query);
        $expectedQuery = $expected['query'] ?? [];
        ksort($query);
        ksort($expectedQuery);
        $this->assertSame($expectedQuery, $query);

        foreach ($expected['headers'] ?? [] as $name => $value) {
            $actual = $request->getHeaderLine($name);
            if ($value === '*') {
                $this->assertNotSame('', $actual, 'Falta el encabezado ' . $name);
            } else {
                $this->assertSame($value, $actual, 'Encabezado ' . $name);
            }
        }

        $body = (string) $request->getBody();
        if (array_key_exists('body', $expected)) {
            $this->assertEquals($expected['body'], json_decode($body, true));
        } elseif (isset($expected['bodyText'])) {
            $this->assertSame($expected['bodyText'], $body);
        } elseif (isset($expected['bodyBase64'])) {
            $this->assertSame(base64_decode($expected['bodyBase64'], true), $body);
        }
    }

    /**
     * @param array<string, mixed> $expected
     */
    private function assertError(array $expected, SigixoApiException $error): void
    {
        $fields = [
            'code' => $error->errorCode,
            'status' => $error->statusCode,
            'retryable' => $error->retryable,
            'path' => $error->path,
            'stage' => $error->stage,
            'jobId' => $error->jobId,
            'batchId' => $error->batchId,
        ];
        foreach ($expected as $name => $value) {
            $this->assertSame($value, $fields[$name], 'Campo del error: ' . $name);
        }
    }

    private function assertSubset(mixed $expected, mixed $actual, string $path = 'result'): void
    {
        if (!is_array($expected)) {
            $this->assertSame($expected, $actual, $path);

            return;
        }

        $this->assertIsArray($actual, $path);
        if ($expected === [] || array_is_list($expected)) {
            $this->assertCount(count($expected), $actual, $path);
        }
        foreach ($expected as $key => $value) {
            $this->assertArrayHasKey($key, $actual, $path);
            $this->assertSubset($value, $actual[$key], $path . '.' . $key);
        }
    }
}
