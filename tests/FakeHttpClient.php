<?php

declare(strict_types=1);

namespace Sigixo\Client\Tests;

use PHPUnit\Framework\Assert;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Cliente PSR-18 de mentira: entrega respuestas (o errores de red) en orden y valida cada petición.
 */
final class FakeHttpClient implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $requests = [];

    /**
     * @param list<array{0: ResponseInterface|\Throwable, 1: (callable(RequestInterface): void)|null}> $steps
     *        Cada paso trae la respuesta (o el error) y, opcionalmente, una validación de la petición.
     */
    public function __construct(private array $steps)
    {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->requests[] = $request;
        if ($this->steps === []) {
            Assert::fail('Petición inesperada: ' . $request->getMethod() . ' ' . $request->getUri());
        }

        [$outcome, $check] = array_shift($this->steps);
        if ($check !== null) {
            $check($request);
        }
        if ($outcome instanceof \Throwable) {
            throw $outcome;
        }

        return $outcome;
    }

    /**
     * Cantidad de pasos que no se consumieron.
     */
    public function remaining(): int
    {
        return count($this->steps);
    }
}
