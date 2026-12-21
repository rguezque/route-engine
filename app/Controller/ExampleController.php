<?php

declare(strict_types=1);

namespace App\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class ExampleController
{
    public static function example(ServerRequestInterface $request, array $params): ResponseInterface
    {
        // Your logic here
        $name = $params['name'] ?? 'World';
        $responseFactory = new \Laminas\Diactoros\ResponseFactory();
        return $responseFactory->createResponse()->withBody((new \Laminas\Diactoros\StreamFactory())->createStream("Hello $name"));
    }
}
