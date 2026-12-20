<?php

declare(strict_types=1);

namespace Core\Routing;

/**
 * Nodo serializable de un árbol de prefijos (Radix/Trie) para rutas dinámicas.
 *
 * @internal
 */
final class RadixNode
{
    /**
     * @param string $prefix
     * @param array<int, RouteDefinition> $routes
     * @param array<string, RadixNode> $children
     */
    public function __construct(
        public string $prefix = '',
        public array $routes = [],
        public array $children = [],
    ) {}

    /**
     * @return array<string, mixed>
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
     * @param array<string, mixed> $data
     * @return self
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
