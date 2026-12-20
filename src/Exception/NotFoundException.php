<?php declare(strict_types = 1);

namespace Core\Exception;

use Throwable;

/**
 * 404 Not Found.
 */
final class NotFoundHttpException extends HttpDispatchException
{
    public function __construct(string $message = 'Not Found', ?Throwable $previous = null)
    {
        parent::__construct(404, $message, [], $previous);
    }
}