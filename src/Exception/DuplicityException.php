<?php

declare(strict_types=1);

namespace RouteEngine\Exception;

use LogicException;

final class DuplicityException extends LogicException
{
    public function __construct(string $method, string $pattern)
    {
        parent::__construct(sprintf('La ruta %s %s ya está registrada.', $method, $pattern));
    }
}
