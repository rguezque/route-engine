<?php

declare(strict_types=1);


use App\Controller\ExampleController;
use App\Controller\UserController;
use App\Middleware\AuthMiddleware;
use RouteEngine\Http\HttpMethod;
use RouteEngine\Routing\RouteGroup;

/** @var \RouteEngine\Routing\Router $router */

$router->get('/', [ExampleController::class, 'example']);
$router->addRoute(HttpMethod::HEAD, '/', [ExampleController::class, 'example']);

$router->group('/api/v1', static function (RouteGroup $group): void {
    // Compartir el prefijo estático evita dividir el índice radix entre users y files.
    $group->get('/{resource:users}/{id:\d+}', [UserController::class, 'show']);
    $group->addRoute(HttpMethod::HEAD, '/{resource:users}/{id:\d+}', [UserController::class, 'show']);
    $group->post('/users', [UserController::class, 'store']);
    $group->get('/{resource:files}/{path:.+}', [UserController::class, 'download']);
    $group->addRoute(HttpMethod::HEAD, '/{resource:files}/{path:.+}', [UserController::class, 'download']);
}, [AuthMiddleware::class]);
