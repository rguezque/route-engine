<?php

declare(strict_types=1);

namespace RouteEngine\Exception;

use RuntimeException;
use Throwable;

/**
 * Excepción base para errores de enrutamiento y despacho HTTP.
 */
class HttpDispatchException extends RuntimeException
{
    /**
     * Constructor de la excepción HTTP de despacho.
     * 
     * @param int $statusCode El código de estado HTTP asociado a la excepción.
     * @param string $message El mensaje de la excepción.
     * @param array<string, string> $headers Las cabeceras HTTP asociadas a la excepción.
     * @param Throwable|null $previous La excepción previa, si existe.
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
