<?php

declare(strict_types=1);

namespace RouteEngine\Routing;


/**
 * Constructor fluido para grupos y subgrupos de rutas.
 */
final class RouteGroup
{
    /**
     * Constructor del grupo de rutas.
     * Inicializa el grupo con un router, un prefijo y middlewares opcionales.
     * @param Router $router El router asociado al grupo.
     * @param string $prefix El prefijo de las rutas del grupo.
     * @param array<int, \RouteEngine\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string> $middlewares Los middlewares aplicables al grupo.
     */
    public function __construct(
        private readonly Router $router,
        private readonly string $prefix,
        private readonly array $middlewares,
    ) {}

    /**
     * Agrega una ruta al grupo con el método, path, handler y middlewares especificados.
     * 
     * @param string|array<int, string> $method Método HTTP o lista de métodos HTTP.
     * @param string $path El path de la ruta.
     * @param array{0: class-string, 1: string}|callable $handler El handler de la ruta.
     * @param array<int, \RouteEngine\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string> $middlewares Los middlewares aplicables a la ruta.
     * @return self El grupo de rutas actualizado.
     */
    public function addRoute(string|array $method, string $path, callable|array $handler, array $middlewares = []): self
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
     * Agrega una ruta GET al grupo con el path, handler y middlewares especificados.
     * 
     * @param string $path El path de la ruta.
     * @param array{0: class-string, 1: string}|callable $handler El handler de la ruta.
     * @param array<int, \RouteEngine\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string> $middlewares Los middlewares aplicables a la ruta.
     * @return self El grupo de rutas actualizado.
     */
    public function get(string $path, callable|array $handler, array $middlewares = []): self
    {
        return $this->addRoute('GET', $path, $handler, $middlewares);
    }

    /**
     * Agrega una ruta POST al grupo con el path, handler y middlewares especificados.
     * 
     * @param string $path El path de la ruta.
     * @param array{0: class-string, 1: string}|callable $handler El handler de la ruta.
     * @param array<int, \RouteEngine\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string> $middlewares Los middlewares aplicables a la ruta.
     * @return self El grupo de rutas actualizado.
     */
    public function post(string $path, callable|array $handler, array $middlewares = []): self
    {
        return $this->addRoute('POST', $path, $handler, $middlewares);
    }

    /**
     * Agrega un subgrupo de rutas con el prefijo, callback y middlewares especificados.
     * 
     * @param string $prefix El prefijo del subgrupo de rutas.
     * @param callable(RouteGroup): void $callback El callback que define las rutas del subgrupo.
     * @param array<int, \RouteEngine\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string> $middlewares Los middlewares aplicables al subgrupo.
     * @return self El grupo de rutas actualizado.
     */
    public function addGroup(string $prefix, callable $callback, array $middlewares = []): self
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

    /**
     * Normaliza un path asegurando que comience con '/' y no tenga barras redundantes.
     * 
     * @param string $path El path a normalizar.
     * @return string El path normalizado.
     */
    private function normalizePath(string $path): string
    {
        $trimmed = '/' . trim($path, '/');
        return $trimmed === '//' ? '/' : $trimmed;
    }
}
