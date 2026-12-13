<?php

declare(strict_types=1);

namespace Sigixo\Client\Tests;

use Sigixo\Client\Client;
use Sigixo\Client\SigixoApiException;
use Sigixo\Client\SigixoTimeoutException;
use Sigixo\Client\Http;
use Sigixo\Client\WebhookSignature;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Psr\Http\Client\NetworkExceptionInterface;
use Psr\Http\Message\RequestInterface;

final class NetworkFailure extends \RuntimeException implements NetworkExceptionInterface
{
    public function __construct(private readonly RequestInterface $request)
    {
        parent::__construct('conexión rechazada');
    }

    public function getRequest(): RequestInterface
    {
        return $this->request;
    }
}

final class ClientTest extends TestCase
{
    private const JSON = ['Content-Type' => 'application/json'];

    private function client(FakeHttpClient $fake, int $maxRetries = 2, ?callable $logger = null): Client
    {
        return new Client('http://sigixo.test/', 'sxk_secret_token', maxRetries: $maxRetries, retryBaseDelayMs: 1, httpClient: $fake, logger: $logger);
    }

    public function testRequiresBaseUrlAndToken(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new Client('', 'sxk_x');
    }

    public function testGeneratedIdempotencyKeyIsAUuidV4AndDiffersPerCall(): void
    {
        $keys = [];
        $capture = function (RequestInterface $request) use (&$keys): void {
            $keys[] = $request->getHeaderLine('Idempotency-Key');
        };
        $ok = new Response(202, self::JSON, '{"jobId":"j","status":2,"warnings":[]}');
        $fake = new FakeHttpClient([[$ok, $capture], [$ok, $capture]]);
        $client = $this->client($fake);

        $client->documents()->submit('<a/>', 'application/xml');
        $client->documents()->submit('<a/>', 'application/xml');

        $this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $keys[0]);
        $this->assertNotSame($keys[0], $keys[1]);
    }

    public function testRetryAfterBeyondTheCapFailsWithoutRetrying(): void
    {
        $fake = new FakeHttpClient([[new Response(429, ['Retry-After' => '80000'], ''), null]]);

        try {
            $this->client($fake)->usage()->get();
            $this->fail('Se esperaba una SigixoApiException.');
        } catch (SigixoApiException $error) {
            $this->assertSame(429, $error->statusCode);
        }
        $this->assertCount(1, $fake->requests);
    }

    public function testNetworkErrorsAreRetriedAndThenReported(): void
    {
        $request = new \GuzzleHttp\Psr7\Request('GET', 'http://sigixo.test');
        $fake = new FakeHttpClient([[new NetworkFailure($request), null], [new NetworkFailure($request), null]]);

        try {
            $this->client($fake, 1)->usage()->get();
            $this->fail('Se esperaba una SigixoApiException.');
        } catch (SigixoApiException $error) {
            $this->assertSame(0, $error->statusCode);
            $this->assertTrue($error->retryable);
            $this->assertStringNotContainsString('sxk_secret_token', $error->getMessage());
        }
        $this->assertCount(2, $fake->requests);
    }

    public function testLoggerNeverReceivesTheTokenOrTheBody(): void
    {
        $logged = [];
        $fake = new FakeHttpClient([
            [new Response(503, [], ''), null],
            [new Response(200, self::JSON, '{"plan":"Inicial"}'), null],
        ]);
        $client = $this->client($fake, 2, function (string $message, array $context) use (&$logged): void {
            $logged[] = $message . json_encode($context);
        });

        $client->usage()->get();

        $this->assertCount(1, $logged);
        $this->assertStringNotContainsString('sxk_secret_token', $logged[0]);
    }

    public function testBatchFromFilesSendsMultipartWithTheFilesField(): void
    {
        $seen = [];
        $fake = new FakeHttpClient([[
            new Response(202, self::JSON, '{"batchId":"b","status":"processing","total":2}'),
            function (RequestInterface $request) use (&$seen): void {
                $seen = ['type' => $request->getHeaderLine('Content-Type'), 'body' => (string) $request->getBody()];
            },
        ]]);

        $result = $this->client($fake)->batches()->create('files', files: [
            ['filename' => 'a.xml', 'content' => '<a/>'],
            ['filename' => 'b.json', 'content' => '{"b":1}'],
        ]);

        $this->assertSame(2, $result['total']);
        $this->assertStringStartsWith('multipart/form-data; boundary=', $seen['type']);
        $this->assertSame(2, substr_count($seen['body'], 'name="files"'));
        $this->assertStringContainsString('filename="a.xml"', $seen['body']);
    }

    public function testUnknownBatchKindIsRejectedBeforeSending(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->client(new FakeHttpClient([]))->batches()->create('rar', 'x');
    }

    public function testWaitForCompletionPollsUntilAFinalStatus(): void
    {
        $fake = new FakeHttpClient([
            [new Response(200, self::JSON, '{"id":"j","status":2}'), null],
            [new Response(200, self::JSON, '{"id":"j","status":3}'), null],
        ]);

        $job = $this->client($fake)->jobs()->waitForCompletion('j', 5.0, 1);

        $this->assertSame(3, $job['status']);
    }

    public function testWaitForCompletionTimesOut(): void
    {
        $pending = new Response(200, self::JSON, '{"id":"j","status":2}');
        $fake = new FakeHttpClient(array_fill(0, 50, [$pending, null]));

        $this->expectException(SigixoTimeoutException::class);
        $this->client($fake)->jobs()->waitForCompletion('j', 0.02, 5);
    }

    public function testDefaultClientAppliesTheConfiguredTimeout(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errorCode, $errorMessage);
        $this->assertNotFalse($server, 'No se pudo abrir el servidor de prueba.');
        $port = parse_url('tcp://' . stream_socket_get_name($server, false), PHP_URL_PORT);
        $client = new Client('http://127.0.0.1:' . $port, 'sxk_secret_token', timeout: 0.3, maxRetries: 0);

        $started = microtime(true);
        try {
            $client->usage()->get();
            $this->fail('Se esperaba una SigixoApiException por tiempo agotado.');
        } catch (SigixoApiException $error) {
            $this->assertTrue($error->retryable);
            $this->assertInstanceOf(\Psr\Http\Client\ClientExceptionInterface::class, $error->getPrevious());
        } finally {
            fclose($server);
        }

        $this->assertLessThan(5.0, microtime(true) - $started);
    }

    public function testErrorWithoutProblemJsonOnlyCarriesTheStatus(): void
    {
        $fake = new FakeHttpClient([[new Response(404, ['Content-Type' => 'text/html'], '<h1>no</h1>'), null]]);

        try {
            $this->client($fake)->usage()->get();
            $this->fail('Se esperaba una SigixoApiException.');
        } catch (SigixoApiException $error) {
            $this->assertSame(404, $error->statusCode);
            $this->assertNull($error->errorCode);
            $this->assertFalse($error->retryable);
        }
    }

    public function testVerifyFileRequiresV2AndCoversJobKeyAndName(): void
    {
        $secret = 's3cret';
        $t = 1700000000;
        $v2 = hash_hmac('sha256', "$t.job-1.key-1.a.pdf.contenido", $secret);
        $v1 = hash_hmac('sha256', "$t.contenido", $secret);
        $header = "t=$t,v1=$v1,v2=$v2";

        $this->assertTrue(WebhookSignature::verifyFile($secret, 'contenido', $header, 'job-1', 'key-1', 'a.pdf', $t));
        $this->assertFalse(WebhookSignature::verifyFile($secret, 'contenido', $header, 'job-2', 'key-1', 'a.pdf', $t));
        $this->assertFalse(WebhookSignature::verifyFile($secret, 'contenido', $header, 'job-1', 'key-2', 'a.pdf', $t));
        $this->assertFalse(WebhookSignature::verifyFile($secret, 'contenido', $header, 'job-1', 'key-1', 'b.pdf', $t));
        $this->assertFalse(WebhookSignature::verifyFile($secret, 'contenido', "t=$t,v1=$v1", 'job-1', 'key-1', 'a.pdf', $t));
        $this->assertFalse(WebhookSignature::verifyFile($secret, 'contenido', $header, 'job-1', 'key-1', 'a.pdf', $t + 301));
    }

    public function testBackoffStopsAtSixtySecondsAndRetryAfterKeepsItsValue(): void
    {
        $delay = static function (int $baseMs, int $attempt, ?string $retryAfter = null): int {
            $client = new Client('http://sigixo.test/', 'sxk_secret_token', retryBaseDelayMs: $baseMs, httpClient: new FakeHttpClient([]));
            $http = (new \ReflectionProperty(Client::class, 'http'))->getValue($client);

            return (new \ReflectionMethod(Http::class, 'delayMs'))->invoke($http, $attempt, $retryAfter);
        };

        $this->assertSame([30000, 60000, 60000, 60000], array_map(static fn (int $attempt): int => $delay(30000, $attempt), [0, 1, 2, 3]));
        $this->assertSame(60000, $delay(500, 100));
        $this->assertSame(5000, $delay(30000, 3, '5'));
    }
}
