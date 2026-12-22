<?php

declare(strict_types=1);

namespace RouteEngine\Contract;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Contrato mínimo para middlewares nativos del router.
 */
interface RouteMiddlewareInterface
{
    /**
     * Procesa la solicitud HTTP y devuelve una respuesta HTTP.
     * 
     * @param ServerRequestInterface $request La solicitud HTTP entrante.
     * @param callable(ServerRequestInterface): ResponseInterface $next La función siguiente que procesa la solicitud.
     * @return ResponseInterface La respuesta HTTP resultante.
     */
    public function process(ServerRequestInterface $request, callable $next): ResponseInterface;
}
