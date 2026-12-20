<?php declare(strict_types = 1);

use Core\Routing\FrontController;
use Core\Routing\Router;
use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\ServerRequestFactory;
use Laminas\Diactoros\StreamFactory;
use Laminas\HttpHandlerRunner\Emitter\SapiEmitter;

require __DIR__ . '/../vendor/autoload.php';
// El nombre del archivo no coincide con la clase NotFoundHttpException para PSR-4.
require_once __DIR__ . '/../src/Exception/NotFoundException.php';

date_default_timezone_set('America/Mexico_City');

$cacheFile = __DIR__ . '/../var/cache/routes.cache.php';
$routesFile = __DIR__ . '/../routes/web.php';

$router = new Router(
    cacheFile: $cacheFile,
    sourceMtimeFile: $routesFile,
    //containerResolver: static fn(string $class): object => $container->get($class),
);

$router->addRoute('GET', '/', [\App\Controller\ExampleController::class, 'example']);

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

$frontController = new FrontController(
    router: $router,
    responseFactory: $responseFactory,
    streamFactory: $streamFactory,
    debug: ($_ENV['APP_ENV'] ?? 'production') !== 'production',
);

$response = $frontController->handle($request);

if (strtoupper($request->getMethod()) === 'HEAD') {
    $response = $response->withBody($streamFactory->createStream(''));
}

(new SapiEmitter())->emit($response);
