<?php

declare(strict_types=1);

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RouteEngine\Contract\RouteMiddlewareInterface;
use RouteEngine\Exception\NotFoundHttpException;
use RouteEngine\Http\Response;
use RouteEngine\Http\ServerRequestFactory;
use RouteEngine\Routing\Router;

require __DIR__ . '/../vendor/autoload.php';

final class CacheTestController
{
    public function show(ServerRequestInterface $request, array $params): ResponseInterface
    {
        return new Response(body: $params['id'] ?? 'ok');
    }
}

final class CacheTestMiddleware implements RouteMiddlewareInterface
{
    public function process(ServerRequestInterface $request, callable $next): ResponseInterface
    {
        return $next($request)->withAddedHeader('X-Cache-Test', 'called');
    }
}

function check(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function request(string $path): ServerRequestInterface
{
    return ServerRequestFactory::fromGlobals(
        server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $path],
        get: [],
        post: [],
        cookie: [],
        files: [],
        body: '',
    );
}

$directory = sys_get_temp_dir() . '/route-engine-cache-test-' . bin2hex(random_bytes(6));
if (!mkdir($directory, 0700)) {
    throw new RuntimeException('No se pudo crear el directorio de prueba.');
}
$cache = $directory . '/routes.php';
$otherCache = $directory . '/other.php';
$blocker = $directory . '/blocker';

try {
    $router = new Router(cacheFile: $cache);
    check(!$router->isLoadedFromCache(), 'La caché aún no existe.');
    $router->useMiddleware(CacheTestMiddleware::class);
    $router->get('/old/{id}', [CacheTestController::class, 'show']);
    check(!file_exists($cache), 'La caché no debe generarse antes del despacho.');

    $response = $router->dispatch(request('/old/123'));
    check((string) $response->getBody() === '123', 'La ruta registrada debe responder.');
    check($response->getHeader('X-Cache-Test') === ['called'], 'Debe ejecutarse el middleware global.');
    check(is_file($cache), 'El primer despacho debe generar la caché.');
    $originalCache = file_get_contents($cache);
    check($originalCache !== false, 'La caché debe poder leerse.');

    $router->get('/late', [CacheTestController::class, 'show']);
    $router->dispatch(request('/late'));
    check(file_get_contents($cache) === $originalCache, 'No debe regenerarse la caché en despachos posteriores.');

    $resolved = [];
    $cachedRouter = new Router($cache, static function (string $class) use (&$resolved): object {
        $resolved[] = $class;
        return new $class();
    });
    check($cachedRouter->isLoadedFromCache(), 'Una instancia nueva debe cargar la caché existente.');
    $response = $cachedRouter->dispatch(request('/old/456'));
    check((string) $response->getBody() === '456', 'La ruta dinámica debe funcionar desde la caché.');
    check($response->getHeader('X-Cache-Test') === ['called'], 'El middleware debe cargarse una sola vez.');
    check(
        $resolved === [CacheTestMiddleware::class, CacheTestController::class],
        'El resolver posicional debe resolver middleware y controlador desde la caché.',
    );
    try {
        $cachedRouter->dispatch(request('/late'));
        throw new RuntimeException('Una ruta registrada después del primer despacho no debe estar en caché.');
    } catch (NotFoundHttpException) {
    }
    check(file_get_contents($cache) === $originalCache, 'La caché cargada no debe reescribirse.');

    check(unlink($cache), 'Debe poder eliminarse la caché.');
    $replacement = new Router(cacheFile: $cache);
    check(!$replacement->isLoadedFromCache(), 'Al eliminar la caché deben registrarse de nuevo las rutas.');
    $replacement->get('/new', [CacheTestController::class, 'show']);
    try {
        $replacement->dispatch(request('/missing'));
        throw new RuntimeException('Una ruta inexistente debe producir 404.');
    } catch (NotFoundHttpException) {
    }
    check(is_file($cache), 'Incluso un despacho 404 debe generar la caché.');
    $reloaded = new Router(cacheFile: $cache);
    check($reloaded->isLoadedFromCache(), 'La caché regenerada debe cargarse.');
    check((string) $reloaded->dispatch(request('/new'))->getBody() === 'ok', 'Debe cargarse la nueva ruta.');
    try {
        $reloaded->dispatch(request('/old/123'));
        throw new RuntimeException('La caché regenerada no debe contener la ruta anterior.');
    } catch (NotFoundHttpException) {
    }

    check(unlink($cache), 'Debe poder eliminarse la caché regenerada.');
    $explicit = new Router(cacheFile: $cache);
    $explicit->get('/explicit', [CacheTestController::class, 'show']);
    $explicit->compileCache($otherCache);
    check(!file_exists($cache), 'Compilar en otra ruta no debe crear la caché configurada.');
    $explicit->dispatch(request('/explicit'));
    check(is_file($cache), 'Compilar en otra ruta no debe impedir la generación automática.');

    check(unlink($cache), 'Debe poder eliminarse la caché automática.');
    $explicit = new Router(cacheFile: $cache);
    $explicit->get('/explicit', [CacheTestController::class, 'show']);
    $explicit->compileCache();
    $beforeDispatch = file_get_contents($cache);
    $explicit->get('/late', [CacheTestController::class, 'show']);
    $explicit->dispatch(request('/late'));
    check(file_get_contents($cache) === $beforeDispatch, 'La compilación explícita no debe repetirse al despachar.');

    file_put_contents($blocker, 'not a directory');
    $failure = new Router(cacheFile: $blocker . '/routes.php');
    set_error_handler(static fn(): bool => true);
    try {
        $failure->dispatch(request('/missing'));
        throw new LogicException('Un fallo de escritura debe producir una excepción.');
    } catch (RuntimeException $exception) {
        check(str_contains($exception->getMessage(), 'directorio de caché'), 'Debe informarse el fallo de escritura.');
    } finally {
        restore_error_handler();
    }

    echo "RouterCacheTest: OK\n";
} finally {
    foreach ([$cache, $otherCache, $blocker] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    rmdir($directory);
}
