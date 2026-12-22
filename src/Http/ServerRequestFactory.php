<?php

declare(strict_types=1);

namespace RouteEngine\Http;

use Psr\Http\Message\UploadedFileInterface;

final class ServerRequestFactory
{
    /**
     * Crea una nueva instancia de ServerRequest a partir de las variables globales o de los parámetros proporcionados.
     *
     * @param array|null $server Parámetros del servidor.
     * @param array|null $get Parámetros de consulta.
     * @param array|null $post Parámetros POST.
     * @param array|null $cookie Parámetros de cookies.
     * @param array|null $files Archivos subidos.
     * @param mixed $body Cuerpo de la solicitud.
     * @return ServerRequest
     */
    public static function fromGlobals(
        ?array $server = null,
        ?array $get = null,
        ?array $post = null,
        ?array $cookie = null,
        ?array $files = null,
        mixed $body = null
    ): ServerRequest {
        $server ??= $_SERVER;
        $get ??= $_GET;
        $post ??= $_POST;
        $cookie ??= $_COOKIE;
        $files ??= $_FILES;

        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));
        $headers = self::extractHeaders($server);
        $uri = self::createUriFromServer($server, $headers);

        $protocol = '1.1';
        if (isset($server['SERVER_PROTOCOL']) && preg_match('#^HTTP/(\d+\.\d+)$#', (string) $server['SERVER_PROTOCOL'], $m)) {
            $protocol = $m[1];
        }

        $stream = match (true) {
            $body instanceof Stream => $body,
            is_string($body) => new Stream($body),
            default => new Stream(fopen('php://input', 'r+')),
        };

        $parsedBody = self::parseBody($method, $headers, $post, $stream);
        $uploadedFiles = self::normalizeFiles($files);

        return new ServerRequest(
            method: $method,
            uri: $uri,
            headers: $headers,
            body: $stream,
            version: $protocol,
            serverParams: $server,
            cookieParams: $cookie,
            queryParams: $get,
            uploadedFiles: $uploadedFiles,
            parsedBody: $parsedBody
        );
    }

    /**
     * Normaliza la estructura de los archivos subidos.
     *
     * @param array<string, mixed> $files Archivos subidos.
     * @return array<string|int, UploadedFileInterface|array> Archivos subidos normalizados.
     */
    public static function normalizeFiles(array $files): array
    {
        $normalized = [];

        foreach ($files as $key => $spec) {
            if ($spec instanceof UploadedFileInterface) {
                $normalized[$key] = $spec;
                continue;
            }

            if (!is_array($spec) || !isset($spec['error'])) {
                continue;
            }

            if (is_array($spec['error'])) {
                $normalized[$key] = self::normalizeNestedSpec(
                    $spec['tmp_name'] ?? [],
                    $spec['size'] ?? [],
                    $spec['error'],
                    $spec['name'] ?? [],
                    $spec['type'] ?? []
                );
                continue;
            }

            $normalized[$key] = new UploadedFile(
                file: (string) ($spec['tmp_name'] ?? ''),
                size: isset($spec['size']) ? (int) $spec['size'] : null,
                error: (int) $spec['error'],
                clientFilename: isset($spec['name']) ? (string) $spec['name'] : null,
                clientMediaType: isset($spec['type']) ? (string) $spec['type'] : null
            );
        }

        return $normalized;
    }

    /**
     * Normaliza la estructura de los archivos subidos anidados.
     *
     * @param array<string, mixed> $tmpNames Nombres temporales de los archivos subidos.
     * @param array<string, mixed> $sizes Tamaños de los archivos subidos.
     * @param array<string, mixed> $errors Códigos de error de los archivos subidos.
     * @param array<string, mixed> $names Nombres originales de los archivos subidos.
     * @param array<string, mixed> $types Tipos MIME de los archivos subidos.
     * @return array<string|int, UploadedFile|array> Archivos subidos normalizados.
     */
    private static function normalizeNestedSpec(
        array $tmpNames,
        array $sizes,
        array $errors,
        array $names,
        array $types
    ): array {
        $result = [];

        foreach ($errors as $key => $error) {
            if (is_array($error)) {
                $result[$key] = self::normalizeNestedSpec(
                    $tmpNames[$key] ?? [],
                    $sizes[$key] ?? [],
                    $error,
                    $names[$key] ?? [],
                    $types[$key] ?? []
                );
                continue;
            }

            $result[$key] = new UploadedFile(
                file: (string) ($tmpNames[$key] ?? ''),
                size: isset($sizes[$key]) ? (int) $sizes[$key] : null,
                error: (int) $error,
                clientFilename: isset($names[$key]) ? (string) $names[$key] : null,
                clientMediaType: isset($types[$key]) ? (string) $types[$key] : null
            );
        }

        return $result;
    }

    /**
     * Extrae los encabezados HTTP de los parámetros del servidor.
     *
     * @param array $server Parámetros del servidor.
     * @return array<string, string> Encabezados HTTP extraídos.
     */
    private static function extractHeaders(array $server): array
    {
        if (function_exists('getallheaders')) {
            $all = getallheaders();
            if (is_array($all)) {
                return array_map(static fn($v): string => (string) $v, $all);
            }
        }

        $headers = [];
        foreach ($server as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace('_', '-', strtolower(substr($key, 5)));
                $headers[$name] = (string) $value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $name = str_replace('_', '-', strtolower($key));
                $headers[$name] = (string) $value;
            }
        }

        return $headers;
    }

    /**
     * Crea una instancia de Uri a partir de los parámetros del servidor y los encabezados HTTP.
     *
     * @param array $server Parámetros del servidor.
     * @param array $headers Encabezados HTTP.
     * @return Uri Instancia de Uri creada a partir de los parámetros del servidor y los encabezados HTTP.
     */
    private static function createUriFromServer(array $server, array $headers): Uri
    {
        $https = $server['HTTPS'] ?? '';
        $forwardedProto = strtolower((string) ($headers['x-forwarded-proto'] ?? $headers['X-Forwarded-Proto'] ?? ''));
        $scheme = ($forwardedProto === 'https' || ($https !== '' && strtolower((string) $https) !== 'off'))
            ? 'https'
            : 'http';

        $hostHeader = $headers['host'] ?? $headers['Host'] ?? '';
        $host = '';
        $port = null;

        if ($hostHeader !== '') {
            if (preg_match('/^(\[[^\]]+\]|[^:]+)(?::(\d+))?$/', $hostHeader, $m)) {
                $host = $m[1];
                $port = isset($m[2]) ? (int) $m[2] : null;
            }
        } else {
            $host = (string) ($server['SERVER_NAME'] ?? $server['SERVER_ADDR'] ?? 'localhost');
            $port = isset($server['SERVER_PORT']) ? (int) $server['SERVER_PORT'] : null;
        }

        $requestUri = (string) ($server['REQUEST_URI'] ?? '/');
        $path = parse_url($requestUri, PHP_URL_PATH) ?: '/';
        $query = parse_url($requestUri, PHP_URL_QUERY) ?: '';

        $uri = (new Uri())
            ->withScheme($scheme)
            ->withHost($host)
            ->withPath($path)
            ->withQuery($query);

        if ($port !== null) {
            $uri = $uri->withPort($port);
        }

        return $uri instanceof Uri ? $uri : new Uri((string) $uri);
    }

    /**
     * Analiza el cuerpo de la solicitud según el método HTTP y el tipo de contenido.
     *
     * @param string $method Método HTTP de la solicitud.
     * @param array $headers Encabezados HTTP de la solicitud.
     * @param array $post Parámetros POST de la solicitud.
     * @param Stream $stream Cuerpo de la solicitud como flujo.
     * @return mixed Cuerpo de la solicitud analizado según el tipo de contenido.
     */
    private static function parseBody(string $method, array $headers, array $post, Stream $stream): mixed
    {
        if (in_array($method, ['GET', 'HEAD'], true)) {
            return null;
        }

        $contentType = strtolower((string) ($headers['content-type'] ?? $headers['Content-Type'] ?? ''));

        if (str_contains($contentType, 'application/json')) {
            if ($stream->isSeekable()) {
                $stream->rewind();
            }
            $raw = $stream->getContents();
            if ($raw === '') {
                return null;
            }
            $decoded = json_decode($raw, true);
            return json_last_error() === JSON_ERROR_NONE ? $decoded : null;
        }

        return $post !== [] ? $post : null;
    }
}
