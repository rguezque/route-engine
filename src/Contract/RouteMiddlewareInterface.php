<?php

declare(strict_types=1);

namespace Core\Contract;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Contrato mínimo para middlewares nativos del router.
 */
interface RouteMiddlewareInterface
{
    /**
     * @param ServerRequestInterface $request
     * @param callable(ServerRequestInterface): ResponseInterface $next
     * @return ResponseInterface
     */
    public function process(ServerRequestInterface $request, callable $next): ResponseInterface;
}
