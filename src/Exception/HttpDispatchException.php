<?php

declare(strict_types=1);

namespace Core\Exception;

use RuntimeException;
use Throwable;

/**
 * Excepción base para errores de enrutamiento y despacho HTTP.
 */
class HttpDispatchException extends RuntimeException
{
    /**
     * @param int $statusCode
     * @param string $message
     * @param array<string, string> $headers
     * @param Throwable|null $previous
     */
    public function __construct(
        public readonly int $statusCode,
        string $message,
        public readonly array $headers = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $statusCode, $previous);
    }
}
