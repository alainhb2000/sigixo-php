<?php

declare(strict_types=1);

namespace Sigixo\Client;

/**
 * El trabajo no llegó a un estado final dentro del tiempo de espera indicado.
 */
final class SigixoTimeoutException extends \RuntimeException
{
    /**
     * @param string $jobId Trabajo que seguía sin terminar.
     */
    public function __construct(public readonly string $jobId)
    {
        parent::__construct('El trabajo no terminó dentro del tiempo de espera.');
    }
}
