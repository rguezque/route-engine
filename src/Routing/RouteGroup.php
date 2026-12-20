<?php

declare(strict_types=1);

namespace Core\Routing;


/**
 * Constructor fluido para grupos y subgrupos de rutas.
 */
final class RouteGroup
{
    /**
     * @param Router $router
     * @param string $prefix
     * @param array<int, \Core\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string> $middlewares
     */
    public function __construct(
        private readonly Router $router,
        private readonly string $prefix,
        private readonly array $middlewares,
    ) {}

    /**
     * @param string $method
     * @param string $path
     * @param array{0: class-string, 1: string}|callable $handler
     * @param array<int, \Core\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string> $middlewares
     * @return self
     */
    public function add(string $method, string $path, callable|array $handler, array $middlewares = []): self
    {
        $fullPath = $this->normalizePath($this->prefix . '/' . ltrim($path, '/'));
        $this->router->addRoute(
            $method,
            $fullPath,
            $handler,
            array_merge($this->middlewares, $middlewares),
        );

        return $this;
    }

    /**
     * @param string $path
     * @param array{0: class-string, 1: string}|callable $handler
     * @param array<int, \Core\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string> $middlewares
     */
    public function get(string $path, callable|array $handler, array $middlewares = []): self
    {
        return $this->add('GET', $path, $handler, $middlewares);
    }

    /**
     * @param string $path
     * @param array{0: class-string, 1: string}|callable $handler
     * @param array<int, \Core\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string> $middlewares
     */
    public function post(string $path, callable|array $handler, array $middlewares = []): self
    {
        return $this->add('POST', $path, $handler, $middlewares);
    }

    /**
     * @param string $prefix
     * @param callable(RouteGroup): void $callback
     * @param array<int, \Core\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string> $middlewares
     * @return self
     */
    public function group(string $prefix, callable $callback, array $middlewares = []): self
    {
        $fullPrefix = $this->normalizePath($this->prefix . '/' . ltrim($prefix, '/'));
        $subGroup = new self(
            $this->router,
            $fullPrefix,
            array_merge($this->middlewares, $middlewares),
        );
        $callback($subGroup);

        return $this;
    }

    private function normalizePath(string $path): string
    {
        $trimmed = '/' . trim($path, '/');
        return $trimmed === '//' ? '/' : $trimmed;
    }
}
