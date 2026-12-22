<?php declare(strict_types = 1);

namespace App\Middleware;

use RouteEngine\Contract\RouteMiddlewareInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\ResponseInterface;

final class AuthMiddleware implements RouteMiddlewareInterface {
    public function process(ServerRequestInterface $request, callable $next): ResponseInterface {
        $request = $request->withAttribute('auth_user', [
            'name' => 'John Doe',
            'sub' => '1234567890',
        ]);
        return $next($request);
    }
}