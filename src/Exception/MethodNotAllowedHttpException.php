<?php
declare(strict_types=1);

namespace Core\Exception;

use Throwable;

/**
 * 405 Method Not Allowed con cabecera Allow ordenada y deduplicada.
 */
final class MethodNotAllowedHttpException extends HttpDispatchException
{
    /**
     * @param array<int, string> $allowedMethods
     * @param string $message
     * @param Throwable|null $previous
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
