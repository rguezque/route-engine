<?php

declare(strict_types=1);

namespace Core\Routing;

use Core\Contract\RouteMiddlewareInterface;
use Psr\Http\Server\MiddlewareInterface;
use Core\Routing\Psr15RequestHandlerAdapter;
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
     * @param RouteMiddlewareInterface|MiddlewareInterface|class-string $middleware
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
     * @param RouteMiddlewareInterface|MiddlewareInterface|class-string $middleware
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
     * @param array<int, RouteMiddlewareInterface|MiddlewareInterface|class-string> $pipeline
     * @param callable(ServerRequestInterface): ResponseInterface $coreHandler
     * @return callable(ServerRequestInterface): ResponseInterface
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
