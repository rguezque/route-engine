<?php

declare(strict_types=1);

namespace RouteEngine\Routing;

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
     * Constructor del adaptador que recibe el siguiente callable en la tubería.
     * 
     * @param callable(ServerRequestInterface): ResponseInterface $next El siguiente callable en la tubería.
     */
    public function __construct(
        private readonly mixed $next,
    ) {}

    /**
     * Maneja la solicitud entrante utilizando el siguiente callable en la tubería.
     * 
     * @param ServerRequestInterface $request La solicitud entrante a manejar.
     * @return ResponseInterface
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var ResponseInterface */
        return ($this->next)($request);
    }
}
