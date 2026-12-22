# Route Engine

Router HTTP para PHP con mensajes PSR-7, fábricas PSR-17, middleware nativo o PSR-15 y caché de rutas compilada. El proyecto incluye una aplicación de ejemplo basada en Laminas Diactoros.

## Requisitos e inicio

- PHP 8.3 o superior y Composer.
- Un servidor web que dirija las peticiones a `public/index.php`.

Desde la raíz del proyecto:

```bash
composer install
php -S 127.0.0.1:8000 -t public public/index.php
```

El servidor integrado es para desarrollo. En producción, configura `public/` como raíz pública y envía al controlador frontal las peticiones que no correspondan a archivos estáticos. No expongas `var/cache/`.

### Probar el ejemplo

```bash
curl -i http://127.0.0.1:8000/
curl -i http://127.0.0.1:8000/api/v1/users/42
curl -i http://127.0.0.1:8000/api/v1/files/docs/readme.txt
curl -i -X POST http://127.0.0.1:8000/api/v1/users \
  -H 'Content-Type: application/json' \
  -d '{"email":"demo@example.com"}'
curl -I http://127.0.0.1:8000/api/v1/users/42
```

La raíz devuelve `Hello World`. El ejemplo de usuario devuelve JSON; el POST responde `201` o `422` si falta un `email` de tipo cadena. La descarga devuelve contenido simulado, no un archivo real. `AuthMiddleware` también es simulado: agrega un usuario fijo y **no autentica** solicitudes.

## Componentes

- `Router` registra y despacha rutas, extrae parámetros, resuelve controladores y middleware y permite compilar o cargar la caché.
- `RadixRouteIndex` guarda rutas estáticas por método y utiliza `RadixNode` para indexar las dinámicas. `RouteDefinition` conserva el patrón compilado, el handler, los parámetros y el middleware de cada ruta.
- `RouteGroup` agrega prefijos y middleware a rutas y subgrupos.
- `HybridMiddlewarePipelineTrait` ejecuta middleware nativo o PSR-15; `Psr15RequestHandlerAdapter` adapta el siguiente paso al contrato PSR-15.
- `HttpRequestHandler` transforma excepciones de despacho en respuestas HTTP y agrega `X-Content-Type-Options: nosniff`. `Psr7Emitter` emite respuestas PSR-7; el ejemplo usa `HttpRequestHandler::handle()` y el `SapiEmitter` de Laminas.
- `HttpDispatchException`, `MethodNotAllowedHttpException` y `NotFoundHttpException` representan errores HTTP; `RouteMiddlewareInterface` define el contrato de middleware nativo.

## Uso del router sin HttpRequestHandler

`Router::dispatch()` solo despacha la solicitud: devuelve una respuesta PSR-7 si encuentra una ruta y lanza excepciones si hay un error. No convierte esas excepciones en respuestas ni emite la respuesta. `HttpRequestHandler` se encarga de ambas cosas (incluidas las respuestas de error y `X-Content-Type-Options`); si no lo usas, tu punto de entrada debe implementarlas. Por ejemplo, guarda lo siguiente como `public/direct.php`:

```php
<?php

declare(strict_types=1);

use App\Controller\ExampleController;
use RouteEngine\Exception\HttpDispatchException;
use RouteEngine\Http\ResponseFactory;
use RouteEngine\Http\ServerRequestFactory;
use RouteEngine\Http\StreamFactory;
use RouteEngine\Http\Psr7Emitter;
use RouteEngine\Routing\Router;

require __DIR__ . '/../vendor/autoload.php';
// El nombre de este archivo no coincide con el de la clase PSR-4.
require __DIR__ . '/../src/Exception/NotFoundException.php';

$router = new Router();
$router->get('/', [ExampleController::class, 'example']);
$router->addRoute('HEAD', '/', [ExampleController::class, 'example']);

$request = ServerRequestFactory::fromGlobals(
    $_SERVER,
    $_GET,
    $_POST,
    $_COOKIE,
    $_FILES,
);
$responseFactory = new ResponseFactory();
$streamFactory = new StreamFactory();

try {
    $response = $router->dispatch($request);
} catch (HttpDispatchException $exception) {
    $response = $responseFactory->createResponse($exception->statusCode);
    foreach ($exception->headers as $name => $value) {
        $response = $response->withHeader($name, $value);
    }
    $response = $response
        ->withHeader('Content-Type', 'text/plain; charset=utf-8')
        ->withBody($streamFactory->createStream($response->getReasonPhrase()));
} catch (Throwable $exception) {
    error_log((string) $exception);
    $response = $responseFactory->createResponse(500)
        ->withHeader('Content-Type', 'text/plain; charset=utf-8')
        ->withBody($streamFactory->createStream('Internal Server Error'));
}

$response = $response->withHeader('X-Content-Type-Options', 'nosniff');

// Manejar solicitudes HEAD devolviendo una respuesta sin cuerpo.
$isHead = strtoupper($request->getMethod()) === 'HEAD';
(new Psr7Emitter())->emit($response, $isHead);
```

Inícialo con `php -S 127.0.0.1:8000 -t public public/direct.php`. `GET /` responde `Hello World`, una ruta desconocida devuelve `404` y `POST /` devuelve `405` con la cabecera `Allow`. La carga explícita de `NotFoundException.php` es necesaria porque la clase `NotFoundHttpException` está en un archivo con otro nombre y no se resuelve con el autoloader PSR-4 del proyecto.

Este ejemplo devuelve errores de texto plano, a diferencia de `HttpRequestHandler`, que negocia JSON o HTML según `Accept` y la ruta. El `catch (HttpDispatchException)` conserva el código de estado y cabeceras como `Allow`; el `catch (Throwable)` registra el detalle en el log y responde `500` sin exponerlo. Adapta el formato y el registro a tu aplicación. `Psr7Emitter` envía las cabeceras y el cuerpo, y omite el cuerpo para `HEAD` cuando se le pasa `true`; no sustituye la conversión de excepciones. En producción, el servidor web debe dirigir las peticiones a este punto de entrada y no exponer archivos internos.

## Rutas y controladores

Las rutas del ejemplo se registran en [`routes/web.php`](routes/web.php). El router dispone de `get()`, `post()` y `addRoute()` para otros métodos; en un grupo se usan `get()`, `post()` y `addRoute()`.

```php
use App\Controller\UserController;

$router->addRoute(['GET', 'POST'], '/users/{id:\d+}', [UserController::class, 'show']);
$router->addRoute('HEAD', '/users/{id:\d+}', [UserController::class, 'show']);
```

Registrar otra vez el mismo método y patrón de ruta normalizado lanza `RouteEngine\Exception\DuplicityException`. El método se compara sin distinguir mayúsculas y se normalizan las barras iniciales y finales; la misma ruta con otro método HTTP sí se permite.

`addRoute()` también acepta una lista de métodos para registrar el mismo patrón y handler más de una vez, una vez por método. Cada método se registra por separado y debe ser único para ese patrón; los middlewares especificados se aplican a todas esas rutas.

Cada controlador recibe un objeto `ServerRequestInterface` y un `array` con los parámetros de la ruta. Si la ruta no tiene parámetros nombrados, el array llega vacío.

### Grupos y subgrupos

Usa `$router->group($prefijo, $callback, $middlewares)` para registrar varias rutas con un prefijo común y middleware compartido. El callback recibe un `RouteGroup`; dentro de él se pueden declarar rutas con `get()`, `post()` o `addRoute()`, y crear subgrupos con `group()`. Los prefijos se concatenan y normalizan, por lo que las barras iniciales y finales son opcionales:

```php
use App\Controller\ExampleController;
use App\Controller\UserController;
use App\Middleware\AuthMiddleware;
use RouteEngine\Routing\RouteGroup;

$router->group('/api/v1', static function (RouteGroup $api): void {
    $api->post('/users', [UserController::class, 'store']);

    $api->group('/admin', static function (RouteGroup $admin): void {
        $admin->get('/status', [ExampleController::class, 'example']);
    });
}, [AuthMiddleware::class]);
```

En este ejemplo, las rutas resultantes son `POST /api/v1/users` y `GET /api/v1/admin/status`. El middleware se acumula por nivel: primero el del grupo exterior, después el del subgrupo y, por último, el middleware que se pase como tercer argumento a la ruta. Los middleware deben implementar `RouteMiddlewareInterface` o PSR-15; también se pueden pasar sus nombres de clase. El `AuthMiddleware` del ejemplo solo agrega un usuario fijo a la solicitud: no realiza autenticación real.

Los callbacks de los grupos se ejecutan inmediatamente al registrar las rutas; no se conservan ni se ejecutan por solicitud. Por ello, las closures son válidas para definir grupos aunque las rutas se compilen en caché. Los grupos no crean reglas especiales de coincidencia: cada ruta resultante se registra en el router igual que una ruta individual.

Un handler `[Clase::class, 'método']` se instancia sin argumentos por defecto y recibe la solicitud PSR-7 y un array de parámetros. También se aceptan callables compatibles, salvo closures: `addRoute()` las rechaza incluso sin caché. La respuesta debe implementar `ResponseInterface`. Como las respuestas PSR-7 son inmutables, conserva el resultado de `withBody()`, `withHeader()`, etc. Si un handler retorna un valor que no implementa `ResponseInterface`, `Router::dispatch()` lanza `UnexpectedValueException`; `HttpRequestHandler` la convierte en una respuesta `500`.

Los parámetros también están disponibles como atributos de la solicitud, tanto individualmente como en `route_params`:

```php
$id = $request->getAttribute('id');
$params = $request->getAttribute('route_params');
```

`{nombre}` coincide con un segmento no vacío; `{id:\d+}` aplica una restricción regex y `{path:.+}` puede abarcar varios segmentos. La ruta solicitada se decodifica con `rawurldecode()` antes de buscarse y se eliminan las barras iniciales y finales redundantes. El método se compara en mayúsculas.

Las rutas estáticas tienen prioridad sobre las dinámicas. La implementación actual del índice dinámico puede no encontrar rutas cuando sus prefijos estáticos se dividen en nodos anidados. El ejemplo usa `/{resource:users}/...` y `/{resource:files}/...` para compartir el mismo prefijo estático `/api/v1/`; prueba las coincidencias al agregar rutas. Los patrones dinámicos se insertan directamente en una expresión regular: los metacaracteres y el delimitador `#` no se escapan automáticamente.

El router no registra `HEAD` ni `OPTIONS` automáticamente. Registra `HEAD` explícitamente si debe estar disponible: el ejemplo lo hace para sus rutas `GET` y elimina el cuerpo antes de emitir la respuesta. Si una ruta existe para otro método, el despacho produce `405` con `Allow`; si no existe, produce `404`. La clase `NotFoundHttpException` está definida en `src/Exception/NotFoundException.php`, cuyo nombre no corresponde a PSR-4; los puntos de entrada que puedan despachar rutas inexistentes deben cargar ese archivo explícitamente, como hace el ejemplo `direct.php` anterior.

## Middleware e inyección de dependencias

Un middleware nativo implementa `RouteEngine\Contract\RouteMiddlewareInterface::process(ServerRequestInterface $request, callable $next): ResponseInterface`. También se admite `Psr\Http\Server\MiddlewareInterface`. Se pueden registrar globalmente con `$router->useMiddleware(...)`, en grupos o en rutas individuales. En el despacho se ejecutan primero los globales, después los del grupo y de la ruta, en su orden de registro; cada uno puede continuar con el siguiente o devolver una respuesta directamente.

Para permitir dependencias en constructores, proporciona un resolver al crear el router:

```php
$router = new \RouteEngine\Routing\Router(
    containerResolver: static fn(string $class): object => $container->get($class),
);
```

El resolver debe devolver una instancia válida para controladores y middleware registrados por nombre de clase. El propio contenedor debe configurarse en la aplicación; no está incluido. Sin resolver, se usa `new $class()`.

## Caché de rutas

La caché guarda el índice compilado y el middleware global como un archivo PHP; no guarda respuestas ni el resolver de dependencias. El `public/index.php` incluido ya intenta cargar `var/cache/routes.cache.php` al iniciar y solo incluye `routes/web.php` cuando no encuentra una caché válida. **No genera la caché automáticamente.**

### Generar

Desde la raíz, después de instalar dependencias y registrar todas las rutas:

```bash
php -r '
require "vendor/autoload.php";
$router = new \RouteEngine\Routing\Router();
require "routes/web.php";
$router->compileCache(__DIR__ . "/var/cache/routes.cache.php");
'
php -l var/cache/routes.cache.php
```

Se crea el directorio si no existe. El proceso que compila necesita permisos de escritura; el servidor solo necesita lectura. `compileCache()` usa un archivo temporal y después lo renombra al destino. Comprueba el resultado en el proceso de despliegue: el método no valida los valores de retorno de todas las operaciones de escritura.

Para comprobar que la aplicación la considera válida:

```bash
php -r '
require "vendor/autoload.php";
$router = new \RouteEngine\Routing\Router(
    cacheFile: __DIR__ . "/var/cache/routes.cache.php",
    routeDefinitionsFile: __DIR__ . "/routes/web.php",
);
if (!$router->isLoadedFromCache()) {
    fwrite(STDERR, "No se cargó una caché válida\n");
    exit(1);
}
echo "Caché cargada\n";
'
```

Al regenerar, crea un `Router` nuevo **sin cargar la caché anterior**, registra las rutas y el middleware global, y llama a `compileCache()`. Así no conservas definiciones antiguas. Usa nombres de clase para middleware y handlers `[Clase::class, 'método']`: la caché se genera con `var_export()` y las instancias de objetos solo se reconstruyen si admiten ese mecanismo. No uses closures como handlers. Las closures del callback de `group()` sí son válidas: se ejecutan al registrar el grupo y no se guardan como handlers.

### Invalidación y despliegue

Con `routeDefinitionsFile`, indica la ruta al archivo que define las rutas; el router solo compara su fecha de modificación y no lo carga automáticamente. La caché se acepta si existe y su fecha de modificación es igual o posterior a la del archivo indicado. Solo se comprueba ese archivo: si las rutas dependen de otros archivos, configuración o variables de entorno, regenera la caché al cambiar cualquiera de ellos. Si no se configura el archivo fuente, o este no existe, una caché existente se considera válida. Evita depender únicamente de marcas de tiempo iguales o preservadas entre despliegues.

Regenera la caché durante cada despliegue con la configuración del entorno y verifica después la carga y las rutas. Si PHP OPcache está configurado para no comprobar cambios, invalida el archivo en los procesos que atienden peticiones o reinicia dichos procesos según tu entorno.

Para desactivarla temporalmente, elimina **solo** el archivo generado y el arranque volverá a registrar las rutas:

```bash
rm -- var/cache/routes.cache.php
```

El archivo de caché se ejecuta con `require`: mantenlo fuera de la raíz pública, protegido contra escritura no autorizada y generado únicamente por procesos confiables. No cargues cachés recibidas de fuentes no confiables.

## Respuestas de error

`HttpRequestHandler::handle()` devuelve JSON con `Content-Type: application/problem+json` cuando `Accept` contiene `application/json` o `+json`, o la ruta comienza por `/api/`; en otros casos devuelve HTML. En producción oculta el detalle de excepciones no controladas. El ejemplo activa el detalle cuando `$_ENV['APP_ENV']` existe y no es `production`: no lo actives en un entorno público. `Router::dispatch()` usado directamente lanza las excepciones; corresponde a la aplicación capturarlas.
