<?php

declare(strict_types=1);

namespace RouteEngine\Exception;

use Throwable;

/**
 * 405 Method Not Allowed con cabecera Allow ordenada y deduplicada.
 */
final class MethodNotAllowedHttpException extends HttpDispatchException
{
    /**
     * Constructor de la excepción HTTP 405 Method Not Allowed.
     * 
     * @param array<int, string> $allowedMethods Los métodos HTTP permitidos.
     * @param string $message El mensaje de la excepción.
     * @param Throwable|null $previous La excepción previa, si existe.
     */
    public function __construct(
        public readonly array $allowedMethods,
        string $message = 'Method Not Allowed',
        ?Throwable $previous = null,
    ) {
        $normalized = array_values(array_unique(array_map('strtoupper', $allowedMethods)));
        sort($normalized);

        parent::__construct(
            405,
            $message,
            ['Allow' => implode(', ', $normalized)],
            $previous,
        );
    }
}
