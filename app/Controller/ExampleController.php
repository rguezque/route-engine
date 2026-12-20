<?php declare(strict_types = 1);
namespace App\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

class ExampleController
{
    public static function example(ServerRequestInterface $request): ResponseInterface
    {
        // Your logic here
        $responseFactory = new \Laminas\Diactoros\ResponseFactory();
        $response = $responseFactory->createResponse();
        return $response->withBody((new \Laminas\Diactoros\StreamFactory())->createStream('Hello World'));
    }
}
