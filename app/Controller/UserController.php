<?php

declare(strict_types=1);

namespace App\Controller;

use Laminas\Diactoros\ResponseFactory;
use Laminas\Diactoros\StreamFactory;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Controlador MVC de ejemplo para recursos de usuario y descargas con wildcard.
 */
final class UserController
{
    public function __construct(
        private readonly ResponseFactory $responseFactory = new ResponseFactory(),
        private readonly StreamFactory $streamFactory = new StreamFactory(),
    ) {}

    /**
     * GET /api/v1/users/{id:\d+}
     *
     * @param ServerRequestInterface $request
     * @param array<string, string> $params
     * @return ResponseInterface
     */
    public function show(ServerRequestInterface $request, array $params = []): ResponseInterface
    {
        $id = (int) ($params['id'] ?? $request->getAttribute('id', 0));

        // Atributo inyectado por un middleware PSR-15 (ej. AuthMiddleware)
        $actor = $request->getAttribute('auth_user');

        return $this->json([
            'data' => [
                'id' => $id,
                'requested_by' => is_array($actor) ? ($actor['sub'] ?? null) : null,
            ],
        ]);
    }

    /**
     * GET /api/v1/files/{path:.+}
     *
     * @param ServerRequestInterface $request
     * @param array<string, string> $params
     * @return ResponseInterface
     */
    public function download(ServerRequestInterface $request, array $params = []): ResponseInterface
    {
        $relativePath = (string) ($params['path'] ?? $request->getAttribute('path', ''));

        if ($relativePath === '' || str_contains($relativePath, "\0")) {
            return $this->json(['error' => 'Ruta inválida'], 400);
        }

        // Normalización defensiva para evitar path traversal en el wildcard
        $segments = array_values(array_filter(
            explode('/', str_replace('\\', '/', $relativePath)),
            static fn(string $segment): bool => $segment !== '' && $segment !== '.' && $segment !== '..',
        ));

        $safePath = implode('/', $segments);
        $content = "Contenido simulado para: {$safePath}\n";

        $response = $this->responseFactory->createResponse(200);
        $stream = $this->streamFactory->createStream($content);

        return $response
            ->withHeader('Content-Type', 'application/octet-stream')
            ->withHeader('Content-Disposition', 'attachment; filename="' . basename($safePath) . '"')
            ->withBody($stream);
    }

    /**
     * POST /api/v1/users
     *
     * @param ServerRequestInterface $request
     * @param array<string, string> $params
     * @return ResponseInterface
     */
    public function store(ServerRequestInterface $request, array $params = []): ResponseInterface
    {
        $rawBody = (string) $request->getBody();
        /** @var array<string, mixed>|null $payload */
        $payload = $rawBody !== '' ? json_decode($rawBody, true) : null;

        if (!is_array($payload) || !isset($payload['email']) || !is_string($payload['email'])) {
            return $this->json(['error' => 'El campo email es obligatorio.'], 422);
        }

        return $this->json([
            'status' => 'created',
            'email' => $payload['email'],
        ], 201);
    }

    /**
     * @param array<string, mixed> $payload
     * @param int $status
     * @return ResponseInterface
     */
    private function json(array $payload, int $status = 200): ResponseInterface
    {
        $encoded = json_encode(
            $payload,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        );

        return $this->responseFactory
            ->createResponse($status)
            ->withHeader('Content-Type', 'application/json; charset=utf-8')
            ->withBody($this->streamFactory->createStream($encoded));
    }
}
