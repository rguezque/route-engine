<?php

declare(strict_types=1);

namespace RouteEngine\Exception;

use Throwable;

/**
 * 404 Not Found.
 */
final class NotFoundHttpException extends HttpDispatchException
{
    /**
     * Constructor de la excepción HTTP 404 Not Found.
     * 
     * @param string $message El mensaje de la excepción.
     * @param Throwable|null $previous La excepción previa, si existe.
     */
    public function __construct(string $message = 'Not Found', ?Throwable $previous = null)
    {
        parent::__construct(404, $message, [], $previous);
    }
}
