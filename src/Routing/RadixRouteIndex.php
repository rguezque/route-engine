<?php

declare(strict_types=1);

namespace RouteEngine\Routing;

use RouteEngine\Exception\DuplicityException;

/**
 * Índice híbrido por método HTTP: O(1) en rutas estáticas + Radix/Trie para dinámicas.
 */
final class RadixRouteIndex
{
    /** @var array<string, array<string, RouteDefinition>> */
    public array $staticRoutes = [];

    /** @var array<string, RadixNode> */
    public array $roots = [];

    /**
     * Inserta una ruta en el índice, utilizando el prefijo estático proporcionado para la optimización.
     * Si la ruta es completamente estática, se almacenará en el índice de rutas estáticas.
     * De lo contrario, se insertará en el árbol Radix correspondiente.
     * 
     * @param RouteDefinition $route
     * @param string $staticPrefix
     * @return void
     */
    public function insert(RouteDefinition $route, string $staticPrefix): void
    {
        $method = $route->method;

        if (!str_contains($route->pattern, '{')) {
            if (isset($this->staticRoutes[$method][$route->pattern])) {
                throw new DuplicityException($method, $route->pattern);
            }

            $this->staticRoutes[$method][$route->pattern] = $route;
            return;
        }

        $root = $this->roots[$method] ??= new RadixNode('');
        $this->insertIntoNode($root, $staticPrefix, $route);
    }

    /**
     * Busca una ruta que coincida con el método HTTP y la ruta proporcionados.
     *
     * @param string $method Método HTTP de la solicitud.
     * @param string $uriPath Ruta de la solicitud.
     * @return array{0: RouteDefinition, 1: array<string, string>}|null Devuelve la definición de ruta y los parámetros extraídos si se encuentra una coincidencia, o null si no se encuentra.
     */
    public function match(string $method, string $uriPath): ?array
    {
        if (isset($this->staticRoutes[$method][$uriPath])) {
            return [$this->staticRoutes[$method][$uriPath], []];
        }

        $root = $this->roots[$method] ?? null;
        if ($root === null) {
            return null;
        }

        return $this->matchNode($root, $uriPath);
    }

    /**
     * Devuelve los métodos HTTP permitidos para la ruta proporcionada.
     *
     * @param string $uriPath Ruta de la solicitud.
     * @return array<int, string> Lista de métodos HTTP permitidos.
     */
    public function allowedMethods(string $uriPath): array
    {
        $allowed = [];
        $methods = array_unique([
            ...array_keys($this->staticRoutes),
            ...array_keys($this->roots),
        ]);

        foreach ($methods as $method) {
            if ($this->match($method, $uriPath) !== null) {
                $allowed[] = $method;
            }
        }

        return $allowed;
    }

    /**
     * Convierte el índice de rutas en un array asociativo.
     * Esto es útil para serializar o almacenar en caché la estructura del índice.
     * 
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $rootsExport = [];
        foreach ($this->roots as $method => $node) {
            $rootsExport[$method] = $node->toArray();
        }

        return [
            'staticRoutes' => array_map(
                static fn(array $map): array => array_map(
                    static fn(RouteDefinition $d): array => $d->toArray(),
                    $map,
                ),
                $this->staticRoutes,
            ),
            'roots' => $rootsExport,
        ];
    }

    /**
     * Crea una instancia de RadixRouteIndex a partir de un array asociativo.
     * Esto es útil para reconstruir el índice desde una estructura serializada o almacenada en caché.
     *
     * @param array<string, mixed> $data Array que contiene las rutas estáticas y los nodos raíz.
     * @return self Instancia de RadixRouteIndex reconstruida.
     */
    public static function fromArray(array $data): self
    {
        $index = new self();

        foreach ($data['staticRoutes'] ?? [] as $method => $map) {
            foreach ($map as $pattern => $d) {
                $index->staticRoutes[$method][$pattern] = RouteDefinition::fromArray($d);
            }
        }

        foreach ($data['roots'] ?? [] as $method => $nodeData) {
            $index->roots[$method] = RadixNode::fromArray($nodeData);
        }

        return $index;
    }

    /**
     * Inserta una ruta en un nodo Radix.
     *
     * @param RadixNode $node Nodo en el que se insertará la ruta.
     * @param string $key Clave de la ruta (prefijo restante).
     * @param RouteDefinition $route Definición de la ruta a insertar.
     */
    private function insertIntoNode(RadixNode $node, string $key, RouteDefinition $route): void
    {
        if ($key === '') {
            $this->appendRoute($node->routes, $route);
            $this->sortRoutesBySpecificity($node->routes);
            return;
        }

        foreach ($node->children as $childKey => $child) {
            $lcp = $this->longestCommonPrefix($key, $childKey);
            if ($lcp === '') {
                continue;
            }

            if ($lcp === $childKey) {
                $remaining = substr($key, strlen($lcp));
                $this->insertIntoNode($child, $remaining, $route);
                return;
            }

            $suffixExisting = substr($childKey, strlen($lcp));
            $suffixNew = substr($key, strlen($lcp));

            $splitNode = new RadixNode(
                prefix: $lcp,
                routes: [],
                children: [$suffixExisting => $child],
            );

            if ($suffixNew === '') {
                $this->appendRoute($splitNode->routes, $route);
                $this->sortRoutesBySpecificity($splitNode->routes);
            } else {
                $routes = [];
                $this->appendRoute($routes, $route);
                $splitNode->children[$suffixNew] = new RadixNode(
                    prefix: $suffixNew,
                    routes: $routes,
                    children: [],
                );
            }

            unset($node->children[$childKey]);
            $node->children[$lcp] = $splitNode;
            return;
        }

        $routes = [];
        $this->appendRoute($routes, $route);
        $node->children[$key] = new RadixNode(prefix: $key, routes: $routes, children: []);
    }

    /**
     * Agrega una definición al nodo y rechaza duplicados del mismo método y patrón.
     *
     * @param array<int, RouteDefinition> $routes
     */
    private function appendRoute(array &$routes, RouteDefinition $route): void
    {
        foreach ($routes as $registeredRoute) {
            if ($registeredRoute->method === $route->method && $registeredRoute->pattern === $route->pattern) {
                throw new DuplicityException($route->method, $route->pattern);
            }
        }

        $routes[] = $route;
    }

    /**
     * Ordena las rutas por especificidad en orden descendente.
     *
     * @param array<int, RouteDefinition> $routes Lista de rutas a ordenar.
     * @return void
     */
    private function sortRoutesBySpecificity(array &$routes): void
    {
        usort(
            $routes,
            static fn(RouteDefinition $a, RouteDefinition $b): int => $b->specificity <=> $a->specificity,
        );
    }

    /**
     * Intenta hacer coincidir una ruta dentro de un nodo Radix.
     *
     * @param RadixNode $node Nodo en el que se realizará la búsqueda.
     * @param string $uriPath Ruta de la solicitud.
     * @return array{0: RouteDefinition, 1: array<string, string>}|null Devuelve la definición de ruta y los parámetros extraídos si se encuentra una coincidencia, o null si no se encuentra.
     */
    private function matchNode(RadixNode $node, string $uriPath): ?array
    {
        foreach ($node->routes as $route) {
            if (preg_match($route->regex, $uriPath, $matches) === 1) {
                $params = [];
                foreach ($route->paramNames as $name) {
                    if (isset($matches[$name])) {
                        $params[$name] = $matches[$name];
                    }
                }
                return [$route, $params];
            }
        }

        foreach ($node->children as $childKey => $child) {
            if (str_starts_with($uriPath, $childKey)) {
                $hit = $this->matchNode($child, $uriPath);
                if ($hit !== null) {
                    return $hit;
                }
            }
        }

        return null;
    }

    /**
     * Calcula el prefijo común más largo entre dos cadenas.
     *
     * @param string $a Primera cadena.
     * @param string $b Segunda cadena.
     * @return string Prefijo común más largo.
     */
    private function longestCommonPrefix(string $a, string $b): string
    {
        $max = min(strlen($a), strlen($b));
        $i = 0;
        while ($i < $max && $a[$i] === $b[$i]) {
            $i++;
        }
        return substr($a, 0, $i);
    }
}
