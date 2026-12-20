<?php

declare(strict_types=1);

namespace Core\Routing;

use Core\Exception\HttpDispatchException;
use Core\Exception\MethodNotAllowedHttpException;
use Core\Exception\NotFoundHttpException;
use Core\Http\Psr7Emitter;
use Core\Routing\Router;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Throwable;

/**
 * Front Controller MVC encargado de despachar el router, normalizar 404/405 y emitir PSR-7.
 */
final class FrontController
{
    /**
     * Constructor del Front Controller.
     *
     * @param Router $router
     * @param ResponseFactoryInterface $responseFactory
     * @param StreamFactoryInterface $streamFactory
     * @param Psr7Emitter $emitter
     * @param bool $debug
     */
    public function __construct(
        private readonly Router $router,
        private readonly ResponseFactoryInterface $responseFactory,
        private readonly StreamFactoryInterface $streamFactory,
        private readonly Psr7Emitter $emitter = new Psr7Emitter(),
        private readonly bool $debug = false,
    ) {}

    /**
     * Maneja la solicitud entrante y devuelve la respuesta correspondiente.
     * 
     * @param ServerRequestInterface $request
     * @return ResponseInterface
     */
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $response = $this->router->dispatch($request);
        } catch (MethodNotAllowedHttpException $e) {
            $response = $this->errorResponse($request, $e->statusCode, 'Method Not Allowed', $e->headers);
        } catch (NotFoundHttpException) {
            $response = $this->errorResponse($request, 404, 'Not Found');
        } catch (HttpDispatchException $e) {
            $response = $this->errorResponse($request, $e->statusCode, $e->getMessage(), $e->headers);
        } catch (Throwable $e) {
            $message = $this->debug ? $e->getMessage() : 'Internal Server Error';
            $response = $this->errorResponse($request, 500, $message);
        }

        return $response->withHeader('X-Content-Type-Options', 'nosniff');
    }

    /**
     * Ejecuta el front controller, manejando la solicitud y emitiendo la respuesta.
     * 
     * @param ServerRequestInterface $request
     * @return void
     */
    public function run(ServerRequestInterface $request): void
    {
        $response = $this->handle($request);
        $isHead = strtoupper($request->getMethod()) === 'HEAD';

        $this->emitter->emit($response, $isHead);
    }

    /**
     * Genera una respuesta de error basada en la solicitud y los parámetros proporcionados.
     *
     * @param ServerRequestInterface $request
     * @param int $statusCode
     * @param string $message
     * @param array<string, string> $headers
     * @return ResponseInterface
     */
    private function errorResponse(
        ServerRequestInterface $request,
        int $statusCode,
        string $message,
        array $headers = [],
    ): ResponseInterface {
        $accept = strtolower($request->getHeaderLine('Accept'));
        $wantsJson = str_contains($accept, 'application/json')
            || str_contains($accept, '+json')
            || str_starts_with($request->getUri()->getPath(), '/api/');

        $response = $this->responseFactory->createResponse($statusCode);

        foreach ($headers as $name => $value) {
            $response = $response->withHeader($name, $value);
        }

        if ($wantsJson) {
            $payload = json_encode(
                [
                    'error' => [
                        'code' => $statusCode,
                        'message' => $message,
                    ],
                ],
                JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
            );

            return $response
                ->withHeader('Content-Type', 'application/problem+json; charset=utf-8')
                ->withBody($this->streamFactory->createStream($payload));
        }

        $safeMessage = htmlspecialchars($message, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $html = "<!doctype html><html lang=\"es\"><head><meta charset=\"utf-8\"><title>{$statusCode}</title></head>"
            . "<body><h1>{$statusCode}</h1><p>{$safeMessage}</p></body></html>";

        return $response
            ->withHeader('Content-Type', 'text/html; charset=utf-8')
            ->withBody($this->streamFactory->createStream($html));
    }
}
