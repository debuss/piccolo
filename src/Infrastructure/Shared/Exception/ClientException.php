<?php declare(strict_types=1);

namespace Infrastructure\Shared\Exception;

use Domain\Shared\Exception\UnavailableException;
use Throwable;

/**
 * Thrown by Infrastructure HTTP clients when an upstream call fails (network error, non-2xx response, ...).
 *
 * It is an UnavailableException for the Domain, which the handlers answer with a 502.
 */
class ClientException extends UnavailableException
{

    public static function create(string $message, ?Throwable $previous = null): self
    {
        return new self($message, previous: $previous);
    }
}
