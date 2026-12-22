<?php

declare(strict_types=1);

namespace RouteEngine\Routing;

/**
 * Nodo serializable de un árbol de prefijos (Radix/Trie) para rutas dinámicas.
 *
 * @internal
 */
final class RadixNode
{
    /**
     * Constructor del nodo de un árbol de prefijos.
     * Inicializa el nodo con un prefijo, rutas y nodos hijos opcionales.
     * @param string $prefix El prefijo del nodo.
     * @param array<int, RouteDefinition> $routes Las rutas asociadas al nodo.
     * @param array<string, RadixNode> $children Los nodos hijos del nodo actual.
     */
    public function __construct(
        public string $prefix = '',
        public array $routes = [],
        public array $children = [],
    ) {}

    /**
     * Convierte el nodo y sus hijos a un array asociativo.
     * @return array<string, mixed> El array asociativo que representa el nodo y sus hijos.
     */
    public function toArray(): array
    {
        $childrenExport = [];
        foreach ($this->children as $key => $child) {
            $childrenExport[$key] = $child->toArray();
        }

        return [
            'prefix' => $this->prefix,
            'routes' => array_map(
                static fn(RouteDefinition $d): array => $d->toArray(),
                $this->routes,
            ),
            'children' => $childrenExport,
        ];
    }

    /**
     * Crea un nodo a partir de un array asociativo que representa el nodo y sus hijos.
     * @param array<string, mixed> $data El array asociativo que representa el nodo y sus hijos.
     * @return self El nodo creado a partir del array asociativo.
     */
    public static function fromArray(array $data): self
    {
        $routes = [];
        foreach ($data['routes'] ?? [] as $d) {
            $routes[] = RouteDefinition::fromArray($d);
        }

        $children = [];
        foreach ($data['children'] ?? [] as $key => $childData) {
            $children[(string) $key] = self::fromArray($childData);
        }

        return new self(
            prefix: (string) ($data['prefix'] ?? ''),
            routes: $routes,
            children: $children,
        );
    }
}
