<?php declare(strict_types = 1);

use Core\Http\HttpMethod;
use Core\Http\HttpRequestHandler;
use Core\Routing\Router;
use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\ServerRequestFactory;
use Laminas\Diactoros\StreamFactory;
use Laminas\HttpHandlerRunner\Emitter\SapiEmitter;

require __DIR__ . '/../vendor/autoload.php';

date_default_timezone_set('America/Mexico_City');

function env(string $key, mixed $default = null): mixed
{
    return $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key) ?: $default;
}

$cacheFile = __DIR__ . '/../var/cache/routes.cache.php';
$routesFile = __DIR__ . '/../routes/web.php';

$router = new Router(
    cacheFile: $cacheFile, // Archivo de caché de rutas.
    routeDefinitionsFile: $routesFile, // Archivo de definición de rutas cuya fecha de modificación se compara con la caché.
    //containerResolver: static fn(string $class): object => $container->get($class),
);

// Cargar las rutas desde el archivo de definición si no se cargaron desde la caché.
// Esto cubre tanto una caché ausente como una que Router considera obsoleta.
if (!$router->isLoadedFromCache()) {
    require $routesFile;
    $router->compileCache($cacheFile);
}

$request = ServerRequestFactory::fromGlobals(
    $_SERVER,
    $_GET,
    $_POST,
    $_COOKIE,
    $_FILES,
);

$responseFactory = new ResponseFactory();
$streamFactory = new StreamFactory();

$appEnv = env('APP_ENV', 'production');

$requestHandler = new HttpRequestHandler(
    router: $router,
    responseFactory: $responseFactory,
    streamFactory: $streamFactory,
    debug: $appEnv !== 'production',
);

$response = $requestHandler->handle($request);

// Manejar solicitudes HEAD devolviendo una respuesta sin cuerpo.
if (strtoupper($request->getMethod()) === HttpMethod::HEAD) {
    $response = $response->withBody($streamFactory->createStream(''));
}

(new SapiEmitter())->emit($response);
