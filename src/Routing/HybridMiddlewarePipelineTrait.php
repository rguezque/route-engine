<?php

declare(strict_types=1);

namespace RouteEngine\Routing;

use RouteEngine\Contract\RouteMiddlewareInterface;
use Psr\Http\Server\MiddlewareInterface;
use RouteEngine\Routing\Psr15RequestHandlerAdapter;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;
use RuntimeException;

/**
 * Resolución híbrida de middlewares (RouteMiddlewareInterface + PSR-15) sin afectar la caché.
 *
 * @internal
 */
trait HybridMiddlewarePipelineTrait
{
    /**
     * Resuelve un middleware dado y lo convierte en un callable compatible con la tubería híbrida.
     * 
     * @param RouteMiddlewareInterface|MiddlewareInterface|class-string $middleware El middleware a resolver.
     * @return callable(ServerRequestInterface, callable(ServerRequestInterface): ResponseInterface): ResponseInterface
     */
    private function resolveMiddlewareCallable(object|string $middleware): callable
    {
        $resolved = $this->instantiateMiddleware($middleware);

        if ($resolved instanceof RouteMiddlewareInterface) {
            return static fn(
                ServerRequestInterface $request,
                callable $next,
            ): ResponseInterface => $resolved->process($request, $next);
        }

        if ($resolved instanceof MiddlewareInterface) {
            return static fn(
                ServerRequestInterface $request,
                callable $next,
            ): ResponseInterface => $resolved->process(
                $request,
                new Psr15RequestHandlerAdapter($next),
            );
        }

        $name = is_object($resolved) ? $resolved::class : (string) $middleware;
        throw new RuntimeException(
            "El middleware {$name} debe implementar RouteMiddlewareInterface o Psr\\Http\\Server\\MiddlewareInterface.",
        );
    }

    /**
     * Instancia un middleware dado, resolviendo su clase si es necesario.
     * 
     * @param RouteMiddlewareInterface|MiddlewareInterface|class-string $middleware El middleware a instanciar.
     * @return RouteMiddlewareInterface|MiddlewareInterface
     */
    private function instantiateMiddleware(object|string $middleware): object
    {
        if ($middleware instanceof RouteMiddlewareInterface || $middleware instanceof MiddlewareInterface) {
            return $middleware;
        }

        if (!is_string($middleware) || !class_exists($middleware)) {
            throw new RuntimeException(
                'Middleware inválido: ' . (is_string($middleware) ? $middleware : get_debug_type($middleware)),
            );
        }

        $resolved = $this->containerResolver !== null
            ? ($this->containerResolver)($middleware)
            : new $middleware();

        if (!$resolved instanceof RouteMiddlewareInterface && !$resolved instanceof MiddlewareInterface) {
            throw new RuntimeException(
                "El middleware {$middleware} no implementa RouteMiddlewareInterface ni PSR-15 MiddlewareInterface.",
            );
        }

        return $resolved;
    }

    /**
     * Construye una tubería de middleware a partir de un array de middlewares y un manejador central.
     * 
     * @param array<int, RouteMiddlewareInterface|MiddlewareInterface|class-string> $pipeline La lista de middlewares a incluir en la tubería.
     * @param callable(ServerRequestInterface): ResponseInterface $coreHandler El manejador central que se ejecutará al final de la tubería.
     * @return callable(ServerRequestInterface): ResponseInterface El callable resultante que representa la tubería completa.
     */
    private function buildMiddlewarePipeline(array $pipeline, callable $coreHandler): callable
    {
        $next = $coreHandler;

        for ($i = count($pipeline) - 1; $i >= 0; $i--) {
            $step = $this->resolveMiddlewareCallable($pipeline[$i]);
            $prevNext = $next;
            $next = static fn(ServerRequestInterface $request): ResponseInterface => $step($request, $prevNext);
        }

        return $next;
    }
}
