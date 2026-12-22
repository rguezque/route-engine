<?php

declare(strict_types=1);

namespace RouteEngine\Routing;

/**
 * Definición inmutable de una ruta compilada.
 */
final readonly class RouteDefinition
{
    /**
     * Constructor de la definición de ruta.
     * 
     * @param string $method
     * @param string $pattern
     * @param string $regex
     * @param array<int, string> $paramNames
     * @param array{0: class-string, 1: string}|callable $handler
     * @param array<int, \RouteEngine\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string> $middlewares
     * @param int $specificity
     */
    public function __construct(
        public string $method,
        public string $pattern,
        public string $regex,
        public array $paramNames,
        public mixed $handler,
        public array $middlewares = [],
        public int $specificity = 0,
    ) {}

    /**
     * Convierte la definición de ruta a un array asociativo.
     * @return array<string, mixed> El array asociativo que representa la definición de ruta.
     */
    public function toArray(): array
    {
        return [
            'method' => $this->method,
            'pattern' => $this->pattern,
            'regex' => $this->regex,
            'paramNames' => $this->paramNames,
            'handler' => $this->handler,
            'middlewares' => $this->middlewares,
            'specificity' => $this->specificity,
        ];
    }

    /**
     * Crea una definición de ruta a partir de un array asociativo.
     * 
     * @param array<string, mixed> $data El array asociativo que representa la definición de ruta.
     * @return self La definición de ruta creada a partir del array asociativo.
     */
    public static function fromArray(array $data): self
    {
        return new self(
            method: (string) $data['method'],
            pattern: (string) $data['pattern'],
            regex: (string) $data['regex'],
            paramNames: $data['paramNames'] ?? [],
            handler: $data['handler'],
            middlewares: $data['middlewares'] ?? [],
            specificity: (int) ($data['specificity'] ?? 0),
        );
    }
}
