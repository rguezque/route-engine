<?php

declare(strict_types=1);

namespace Core\Routing;

use Psr\Http\Server\RequestHandlerInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;

/**
 * Adaptador interno de un solo uso para ejecutar PSR-15 MiddlewareInterface dentro del pipeline.
 *
 * @internal
 */
final class Psr15RequestHandlerAdapter implements RequestHandlerInterface
{
    /**
     * @param callable(ServerRequestInterface): ResponseInterface $next
     */
    public function __construct(
        private readonly mixed $next,
    ) {}

    /**
     * @param ServerRequestInterface $request
     * @return ResponseInterface
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var ResponseInterface */
        return ($this->next)($request);
    }
}
