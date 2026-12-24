<?php

declare(strict_types=1);

namespace RouteEngine\Routing;

use RouteEngine\Exception\DuplicityException;
use RouteEngine\Exception\MethodNotAllowedHttpException;
use RouteEngine\Exception\NotFoundHttpException;
use Closure;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;
use UnexpectedValueException;

/**
 * Router MVC liviano, extensible y cacheable con Radix/Trie y pipeline híbrido PSR-15.
 */
final class Router
{
    /** Trait que proporciona la funcionalidad de pipeline híbrido de middlewares. */
    use HybridMiddlewarePipelineTrait;

    /** @var RadixRouteIndex Índice de rutas. */
    private RadixRouteIndex $routeIndex;

    /** @var array<int, \RouteEngine\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string> */
    private array $globalMiddlewares = [];

    /** @var bool Indica si las rutas se cargaron desde la caché. */
    private bool $loadedFromCache = false;

    /** @var bool Indica si debe generarse la caché antes del primer despacho. */
    private bool $cacheNeedsCompilation = false;

    /**
     * Constructor del router.
     * Inicializa el índice de rutas y carga la caché si está disponible.
     * 
     * @param string|null $cacheFile La ruta al archivo de caché de rutas.
     * @param callable(class-string): object|null $containerResolver La función que resuelve instancias de clases desde el contenedor.
     */
    public function __construct(
        private readonly ?string $cacheFile = null,
        private readonly mixed $containerResolver = null,
    ) {
        $this->routeIndex = new RadixRouteIndex();

        if ($this->cacheFile !== null) {
            if (is_file($this->cacheFile)) {
                $this->loadCache($this->cacheFile);
            } else {
                $this->cacheNeedsCompilation = true;
            }
        }
    }

    /**
     * Indica si las rutas se cargaron desde la caché.
     * @psalm-assert-if-true true $this->loadedFromCache
     * @return bool
     */
    public function isLoadedFromCache(): bool
    {
        return $this->loadedFromCache;
    }

    /**
     * Registra un middleware global que se aplicará a todas las rutas.
     * 
     * @param \RouteEngine\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string $middleware
     * @return self
     */
    public function useMiddleware(object|string $middleware): self
    {
        $this->globalMiddlewares[] = $middleware;
        return $this;
    }

    /**
     * Define un grupo de rutas con un prefijo común y middlewares opcionales.
     *
     * @param string $prefix
     * @param callable(RouteGroup): void $callback
     * @param array<int, \RouteEngine\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string> $middlewares
     * @return self
     */
    public function addGroup(string $prefix, callable $callback, array $middlewares = []): self
    {
        $group = new RouteGroup($this, $prefix, $middlewares);
        $callback($group);
        return $this;
    }

    /**
     * Registra una ruta que responde a solicitudes GET.
     * 
     * @param string $path
     * @param array{0: class-string, 1: string}|callable $handler
     * @param array<int, \RouteEngine\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string> $middlewares
     */
    public function get(string $path, callable|array $handler, array $middlewares = []): self
    {
        return $this->addRoute('GET', $path, $handler, $middlewares);
    }

    /**
     * Registra una ruta que responde a solicitudes POST.
     * 
     * @param string $path
     * @param array{0: class-string, 1: string}|callable $handler
     * @param array<int, \RouteEngine\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string> $middlewares
     */
    public function post(string $path, callable|array $handler, array $middlewares = []): self
    {
        return $this->addRoute('POST', $path, $handler, $middlewares);
    }

    /**
     * Registra una ruta que responde a cualquier método HTTP.
     * 
     * @param string|array<int, string> $method Método HTTP o lista de métodos HTTP.
     * @param string $path
     * @param array{0: class-string, 1: string}|callable $handler
     * @param array<int, \RouteEngine\Contract\RouteMiddlewareInterface|\Psr\Http\Server\MiddlewareInterface|class-string> $middlewares
     * @return self
     * @throws DuplicityException Si ya se registró el mismo patrón para el mismo método HTTP.
     */
    public function addRoute(string|array $method, string $path, callable|array $handler, array $middlewares = []): self
    {
        if (is_array($method)) {
            if ($method === []) {
                throw new InvalidArgumentException('La lista de métodos HTTP no puede estar vacía.');
            }

            $methods = [];
            foreach ($method as $httpMethod) {
                if (!is_string($httpMethod)) {
                    throw new InvalidArgumentException('Cada método HTTP debe ser una cadena.');
                }

                $normalizedMethod = strtoupper($httpMethod);
                if (isset($methods[$normalizedMethod])) {
                    throw new DuplicityException($normalizedMethod, $this->normalizePath($path));
                }

                $methods[$normalizedMethod] = true;
            }

            foreach (array_keys($methods) as $httpMethod) {
                $this->addRoute($httpMethod, $path, $handler, $middlewares);
            }

            return $this;
        }

        if (is_array($handler) && (count($handler) !== 2 || !is_string($handler[0]) || !is_string($handler[1]))) {
            throw new InvalidArgumentException('El handler MVC debe ser [ControllerClass::class, "method"].');
        }

        if (is_object($handler) && $handler instanceof Closure) {
            throw new InvalidArgumentException('Evita Closures en rutas si planeas usar caché compilada; usa [Controller::class, "action"].');
        }

        $method = strtoupper($method);
        $normalized = $this->normalizePath($path);
        [$regex, $paramNames, $specificity] = $this->compilePattern($normalized);

        $definition = new RouteDefinition(
            method: $method,
            pattern: $normalized,
            regex: $regex,
            paramNames: $paramNames,
            handler: $handler,
            middlewares: $middlewares,
            specificity: $specificity,
        );

        $bracePos = strpos($normalized, '{');
        $staticPrefix = $bracePos === false ? $normalized : substr($normalized, 0, $bracePos);
        $this->routeIndex->insert($definition, $staticPrefix);

        return $this;
    }

    /**
     * Compila y guarda la caché de rutas en el archivo especificado.
     *
     * @param string|null $targetPath Ruta del archivo de caché. Si es null, se usará la ruta configurada en el router.
     * @return void
     */
    public function compileCache(?string $targetPath = null): void
    {
        $path = $targetPath ?? $this->cacheFile;
        if ($path === null) {
            throw new RuntimeException('No se especificó ruta de caché.');
        }

        $payload = [
            'globalMiddlewares' => $this->globalMiddlewares,
            'index' => $this->routeIndex->toArray(),
        ];

        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0o750, true) && !is_dir($dir)) {
            throw new RuntimeException("No se pudo crear el directorio de caché: {$dir}");
        }

        $tmpFile = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        $phpCode = "<?php\n\ndeclare(strict_types=1);\n\nreturn " . var_export($payload, true) . ";\n";

        try {
            if (file_put_contents($tmpFile, $phpCode, LOCK_EX) !== strlen($phpCode)) {
                throw new RuntimeException("No se pudo escribir la caché de rutas: {$tmpFile}");
            }
            if (!rename($tmpFile, $path)) {
                throw new RuntimeException("No se pudo guardar la caché de rutas: {$path}");
            }
        } finally {
            if (is_file($tmpFile)) {
                unlink($tmpFile);
            }
        }

        if ($path === $this->cacheFile) {
            $this->cacheNeedsCompilation = false;
        }
    }

    /**
     * Despacha la solicitud entrante a la ruta correspondiente y devuelve la respuesta.
     * Lanza MethodNotAllowedHttpException si el método no está permitido.
     * Lanza NotFoundHttpException si no se encuentra la ruta.
     * 
     * @throws MethodNotAllowedHttpException
     * @throws NotFoundHttpException
     * @throws UnexpectedValueException Si el handler no devuelve una respuesta PSR-7.
     * @param ServerRequestInterface $request
     * @return ResponseInterface
     */
    public function dispatch(ServerRequestInterface $request): ResponseInterface
    {
        if ($this->cacheNeedsCompilation) {
            $this->compileCache();
        }

        $method = strtoupper($request->getMethod());
        $uriPath = $this->normalizePath(rawurldecode($request->getUri()->getPath()));

        $match = $this->routeIndex->match($method, $uriPath);

        if ($match === null) {
            $allowed = $this->routeIndex->allowedMethods($uriPath);
            if ($allowed !== []) {
                throw new MethodNotAllowedHttpException($allowed);
            }
            throw new NotFoundHttpException();
        }

        [$matchedRoute, $params] = $match;

        $requestWithParams = $request->withAttribute('route_params', $params);
        foreach ($params as $key => $value) {
            $requestWithParams = $requestWithParams->withAttribute($key, $value);
        }

        $pipeline = array_merge($this->globalMiddlewares, $matchedRoute->middlewares);

        $coreHandler = fn(ServerRequestInterface $req): ResponseInterface => $this->invokeHandler(
            $matchedRoute->handler,
            $req,
            $params,
        );

        $runner = $this->buildMiddlewarePipeline($pipeline, $coreHandler);

        return $runner($requestWithParams);
    }

    /**
     * Invoca el manejador de la ruta con la solicitud y los parámetros proporcionados.
     *
     * @param array{0: class-string, 1: string}|callable $handler
     * @param ServerRequestInterface $request
     * @param array<string, string> $params
     * @return ResponseInterface
     * @throws UnexpectedValueException Si el handler no devuelve una respuesta PSR-7.
     */
    private function invokeHandler(mixed $handler, ServerRequestInterface $request, array $params): ResponseInterface
    {
        if (is_array($handler)) {
            [$controllerClass, $action] = $handler;
            $controller = $this->containerResolver !== null
                ? ($this->containerResolver)($controllerClass)
                : new $controllerClass();

            $response = $controller->{$action}($request, $params);
        } elseif (is_callable($handler)) {
            $response = $handler($request, $params);
        } else {
            throw new RuntimeException('Handler de ruta inválido.');
        }

        if (!$response instanceof ResponseInterface) {
            throw new UnexpectedValueException(
                'El handler de la ruta debe devolver una instancia de ResponseInterface; recibió ' . get_debug_type($response) . '.',
            );
        }

        return $response;
    }

    /**
     * Compila un patrón de ruta en una expresión regular y calcula su especificidad.
     *
     * @param string $pattern Patrón de ruta a compilar.
     * @return array{0: string, 1: array<int, string>, 2: int} Array que contiene la expresión regular compilada, los nombres de los parámetros y la especificidad.
     */
    private function compilePattern(string $pattern): array
    {
        $paramNames = [];
        $specificity = strlen($pattern) * 10;

        $regex = preg_replace_callback(
            '/\{([a-zA-Z_][a-zA-Z0-9_]*)(?::([^{}]+(?:\{[^{}]*\})?))?\}/',
            static function (array $matches) use (&$paramNames, &$specificity): string {
                $name = $matches[1];
                $constraint = $matches[2] ?? '[^/]+';
                $paramNames[] = $name;

                if (str_contains($constraint, '.*') || str_contains($constraint, '.+')) {
                    $specificity -= 1000;
                } elseif ($constraint === '[^/]+') {
                    $specificity -= 100;
                } else {
                    $specificity -= 20;
                }

                return '(?P<' . $name . '>' . $constraint . ')';
            },
            $pattern,
        );

        if ($regex === null) {
            throw new InvalidArgumentException("No se pudo compilar el patrón: {$pattern}");
        }

        return ['#^' . $regex . '$#u', $paramNames, $specificity];
    }

    /**
     * Normaliza la ruta eliminando barras diagonales redundantes.
     *
     * @param string $path Ruta a normalizar.
     * @return string Ruta normalizada.
     */
    private function normalizePath(string $path): string
    {
        $trimmed = '/' . trim($path, '/');
        return $trimmed === '//' ? '/' : $trimmed;
    }

    /**
     * Carga la caché de rutas desde el archivo especificado.
     *
     * @param string $cacheFile Ruta del archivo de caché.
     */
    private function loadCache(string $cacheFile): void
    {
        /** @var array{globalMiddlewares?: array<int, mixed>, index?: array<string, mixed>} $data */
        $data = require $cacheFile;

        $this->globalMiddlewares = $data['globalMiddlewares'] ?? [];
        $this->routeIndex = RadixRouteIndex::fromArray($data['index'] ?? []);
        $this->loadedFromCache = true;
    }
}
