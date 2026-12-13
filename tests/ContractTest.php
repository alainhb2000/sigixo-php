<?php

declare(strict_types=1);

namespace Sigixo\Client\Tests;

use Sigixo\Client\Client;
use Sigixo\Client\FileResult;
use Sigixo\Client\SigixoApiException;
use Sigixo\Client\RenderResult;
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
        // En el repositorio público de Packagist los escenarios van junto a la prueba; en el monorepo, en sdks/contract-tests.
        $path = is_file(__DIR__ . '/scenarios.json')
            ? __DIR__ . '/scenarios.json'
            : __DIR__ . '/../../contract-tests/scenarios.json';
        $json = file_get_contents($path);
        foreach (json_decode((string) $json, true, 512, JSON_THROW_ON_ERROR) as $scenario) {
            yield $scenario['name'] => [$scenario];
        }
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

        $steps = [];
        foreach ($scenario['exchanges'] as $exchange) {
            $expected = $exchange['request'];
            $steps[] = [
                $this->buildResponse($exchange['response']),
                function (RequestInterface $request) use ($expected): void {
                    $this->assertRequest($expected, $request);
                },
            ];
        }
        $fake = new FakeHttpClient($steps);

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

        return match ($operation) {
            'documents.submit' => $client->documents()->submit(
                $content,
                $input['contentType'],
                $input['templateId'] ?? null,
                $input['idempotencyKey'] ?? null,
            ),
            'render' => $this->describeFile($client->render(
                $content,
                $input['contentType'],
                $input['format'] ?? null,
                $input['templateId'] ?? null,
                ruleId: $input['ruleId'] ?? null,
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
