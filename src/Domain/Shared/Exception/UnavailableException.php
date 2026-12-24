<?php declare(strict_types=1);

namespace Domain\Shared\Exception;

use RuntimeException;

/**
 * Thrown when a resource cannot be obtained for now, whatever the reason (it says nothing about its existence).
 *
 * The Infrastructure extends it with its own exceptions, so that the Application can handle the failure without knowing
 * where the resource comes from.
 */
class UnavailableException extends RuntimeException
{
}
