# Route Engine

Router HTTP para PHP que despacha solicitudes PSR-7 a handlers, admite middleware nativo y PSR-15, y puede guardar el índice de rutas en caché.

## Requisitos e instalación

- PHP 8.3 o superior.
- Composer.
- Una implementación PSR-7 y, si usas `HttpRequestHandler`, factories PSR-17. El paquete incluye factories PSR-7 propias.

Instala el paquete en tu aplicación:

```bash
composer require rguezque/route-engine
```

Configura el servidor web para enviar las solicitudes de la aplicación a un punto de entrada PHP y establece el directorio público como raíz web. Mantén los archivos de configuración y caché fuera de esa raíz.

## Implementación básica

Define un controlador que acepte una solicitud PSR-7 y los parámetros de ruta, y devuelva una respuesta PSR-7:

```php
<?php

declare(strict_types=1);

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RouteEngine\Http\ResponseFactory;
use RouteEngine\Http\StreamFactory;

final class ResourceController
{
    public function show(ServerRequestInterface $request, array $params): ResponseInterface
    {
        $body = (new StreamFactory())->createStream(
            'Resource ID: ' . $params['id'],
        );

        return (new ResponseFactory())->createResponse()
            ->withHeader('Content-Type', 'text/plain; charset=utf-8')
            ->withBody($body);
    }
}
```

Registra rutas y configura el punto de entrada para crear la solicitud, despacharla y emitir la respuesta:

```php
<?php

declare(strict_types=1);

use RouteEngine\Http\HttpRequestHandler;
use RouteEngine\Http\ResponseFactory;
use RouteEngine\Http\ServerRequestFactory;
use RouteEngine\Http\StreamFactory;
use RouteEngine\Routing\Router;

require __DIR__ . '/../vendor/autoload.php';

date_default_timezone_set('America/Mexico_City');

$cacheFile = __DIR__ . '/../var/cache/routes.cache.php';
$routesFile = __DIR__ . '/../routes/web.php';

$router = new Router(
    cacheFile: $cacheFile,
);

// Registrar todas las rutas solo cuando no se cargaron desde la caché.
if (!$router->isLoadedFromCache()) {
    require $routesFile;
    $router->get('/resources/{id:\d+}', [ResourceController::class, 'show']);
}

$request = ServerRequestFactory::fromGlobals();
$handler = new HttpRequestHandler(
    router: $router,
    responseFactory: new ResponseFactory(),
    streamfactory: new StreamFactory(),
    debug: ($_ENV['APP_ENV'] ?? 'production') !== 'production'
);
$handler->run($request);
```

`HttpRequestHandler::run()` despacha y emite la respuesta. Si la aplicación ya administra la emisión, usa `handle()` para obtener la respuesta sin emitirla. También puedes usar una implementación PSR-7/PSR-17 distinta e integrar su creación de solicitudes, respuestas y flujos con el router.

```php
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
$isHead = strtoupper($request->getMethod()) === 'HEAD';

(new \RouteEngine\Http\Psr7Emitter())->emit($response, $isHead);
```

## Rutas y handlers

`Router` ofrece `get()`, `post()` y `addRoute()` para registrar rutas. `addRoute()` acepta un método HTTP o una lista de métodos:

```php
$router->addRoute('GET', '/resources/{id:\d+}', [ResourceController::class, 'show']);
$router->addRoute(['GET', 'HEAD'], '/health', [HealthController::class, 'check']);
```

Un handler puede ser `[ClaseControladora::class, 'método']` o un callable compatible. Los handlers reciben `ServerRequestInterface` y un array de parámetros, y deben devolver `ResponseInterface`. Las respuestas PSR-7 son inmutables: conserva el valor devuelto por `withHeader()`, `withBody()` y otros métodos `with*()`. Las closures no se aceptan como handlers.

Las rutas aceptan parámetros con nombre:

- `/resources/{id}` captura un segmento no vacío.
- `/resources/{id:\d+}` restringe el parámetro mediante una expresión regular.
- `/files/{path:.+}` permite que el parámetro abarque varios segmentos.

Los parámetros se pasan al handler y se agregan a la solicitud como atributos individuales y como `route_params`. El router decodifica la ruta con `rawurldecode()`, elimina barras iniciales y finales redundantes y compara los métodos HTTP sin distinguir mayúsculas. Las rutas estáticas tienen prioridad sobre las dinámicas. Los patrones se insertan directamente en una expresión regular delimitada por `#`; escapa los metacaracteres y el delimitador según sea necesario.

El índice Radix dinámico puede no encontrar rutas cuando los prefijos estáticos compartidos se dividen en nodos anidados. Añade pruebas de integración para las combinaciones de rutas dinámicas que registres, especialmente si comparten prefijos.

Si se registra dos veces el mismo patrón normalizado para el mismo método, se lanza `DuplicityException`. El mismo patrón se puede registrar con métodos diferentes. El router no registra `HEAD` ni `OPTIONS` automáticamente: regístralos explícitamente cuando deban estar disponibles.

Cuando la ruta existe pero no admite el método solicitado, `dispatch()` lanza una excepción de despacho HTTP `405` con la cabecera `Allow`. Si la ruta no existe, lanza una excepción `404`. `dispatch()` no convierte las excepciones en respuestas ni las emite; la aplicación puede capturarlas o delegar el manejo a `HttpRequestHandler`.

## Grupos

Usa grupos para compartir un prefijo y middleware entre rutas. Los prefijos de subgrupos se concatenan y normalizan:

```php
use RouteEngine\Routing\RouteGroup;

$router->addGroup('/api/v1', static function (RouteGroup $api): void {
    $api->get('/resources/{id}', [ResourceController::class, 'show']);

    $api->addGroup('/admin', static function (RouteGroup $admin): void {
        $admin->post('/resources', [ResourceController::class, 'store']);
    });
});
```

Los grupos registran sus rutas inmediatamente cuando se ejecuta el callback; no se ejecutan por solicitud. El middleware se acumula en este orden: global, grupo exterior, subgrupos y ruta.

## Middleware e inyección de dependencias

El middleware puede implementar `RouteEngine\Contract\RouteMiddlewareInterface` o `Psr\Http\Server\MiddlewareInterface`. Regístralo globalmente con `useMiddleware()`, en un grupo o en una ruta. Cada middleware puede continuar con el siguiente paso o devolver directamente una respuesta.

```php
$router->useMiddleware(RequestLoggingMiddleware::class);
$router->get('/resources/{id}', [ResourceController::class, 'show'], [
    AccessControlMiddleware::class,
]);
```

Puedes pasar instancias de middleware o nombres de clase. Para resolver controladores y middleware con dependencias de constructor, proporciona un resolver al crear el router:

```php
$router = new Router(
    containerResolver: static fn(string $class): object => $container->get($class),
);
```

El resolver debe devolver una instancia válida de la clase solicitada. Sin resolver, las clases de controladores y middleware se instancian sin argumentos. La configuración del contenedor corresponde a la aplicación.

## Manejo de errores y emisión

`HttpRequestHandler::handle()` convierte errores de despacho en respuestas HTTP y añade `X-Content-Type-Options: nosniff`. Según `Accept` y la ruta, genera errores JSON (`application/problem+json`) o HTML. Los errores no controlados responden `500`; activa el modo de depuración solo en entornos no públicos. `run()` llama a `handle()` y emite la respuesta.

`Psr7Emitter` emite estado, cabeceras y cuerpo por fragmentos, preserva cabeceras múltiples como `Set-Cookie` y omite el cuerpo para `HEAD`, `204` y `304`. Si usas `dispatch()` directamente, tu aplicación es responsable de capturar excepciones, construir respuestas de error y decidir cómo emitirlas.

## Caché de rutas

La caché almacena el índice compilado y el middleware global como un archivo PHP. No almacena respuestas ni el resolver de dependencias. Si se configura `cacheFile`, el router carga el archivo existente al construirse; si no existe, lo genera automáticamente al comenzar el primer `dispatch()`, incluso si la ruta solicitada no existe. Sin `cacheFile` no se genera automáticamente.

Registra **todas** las rutas y el middleware global antes del primer despacho y solo cuando no se hayan cargado desde la caché. Los registros posteriores al primer despacho no se agregan automáticamente a la caché:

```php
$router = new Router(cacheFile: __DIR__ . '/../var/cache/routes.cache.php');

if (!$router->isLoadedFromCache()) {
    $router->useMiddleware(RequestLoggingMiddleware::class);
    require __DIR__ . '/../routes/web.php';
}

// El primer dispatch genera la caché si no existía.
$response = $router->dispatch($request);
```

La caché existente se considera vigente sin comprobar archivos fuente. Después de cambiar cualquier ruta o middleware guardado en ella, elimina el archivo de caché; una nueva instancia del router registrará las definiciones y lo regenerará en el siguiente despacho. Las instancias que ya cargaron rutas conservan su índice en memoria y deben reiniciarse. Si OPcache está configurado para no validar cambios, invalida también su caché o reinicia PHP al desplegar.

También puedes generar o reemplazar la caché explícitamente, por ejemplo durante el despliegue, después de registrar todas las definiciones:

```php
$router = new Router();
$router->useMiddleware(RequestLoggingMiddleware::class);
require __DIR__ . '/../routes/web.php';
$router->compileCache(__DIR__ . '/../var/cache/routes.cache.php');
```

Para evitar que las solicitudes de un despliegue simultáneo regeneren versiones distintas, genera la caché durante el despliegue y verifica que la aplicación la cargue correctamente. Si se genera automáticamente, el proceso de la aplicación necesita permiso de escritura en el directorio; si se genera durante el despliegue, solo necesita lectura. Protege el archivo: se ejecuta mediante `require` y no debe poder modificarse por usuarios no confiables. Usa nombres de clase para handlers y middleware si necesitas caché; el formato no puede reconstruir cualquier instancia arbitraria de objeto.

## Características

- Enrutamiento HTTP con rutas estáticas y parámetros dinámicos con restricciones regex.
- Índice de rutas por método HTTP: acceso directo para rutas estáticas y estructura Radix para dinámicas.
- Extracción de parámetros hacia el handler y atributos de la solicitud.
- Grupos y subgrupos con prefijos y middleware acumulables.
- Compatibilidad con middleware propio y PSR-15.
- Integración con contenedores mediante un resolver opcional.
- Manejo de errores HTTP y emisión PSR-7 opcionales.
- Caché compilada para el índice de rutas y los middlewares globales.
