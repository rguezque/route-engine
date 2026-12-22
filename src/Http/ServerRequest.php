<?php

declare(strict_types=1);

namespace RouteEngine\Http;

use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriInterface;

final class ServerRequest extends Request implements ServerRequestInterface
{
    /**
     * Constructor de la solicitud HTTP del servidor.
     *
     * @param string $method Método HTTP.
     * @param string|UriInterface $uri URI de la solicitud.
     * @param array $headers Encabezados de la solicitud.
     * @param string|StreamInterface|null $body Cuerpo de la solicitud.
     * @param string $version Versión del protocolo HTTP.
     * @param array $serverParams Parámetros del servidor.
     * @param array $cookieParams Parámetros de cookies.
     * @param array $queryParams Parámetros de consulta.
     * @param array $uploadedFiles Archivos subidos.
     * @param mixed $parsedBody Cuerpo analizado.
     * @param array $attributes Atributos de la solicitud.
     */
    public function __construct(
        string $method,
        string|UriInterface $uri,
        array $headers = [],
        string|StreamInterface|null $body = null,
        string $version = '1.1',
        private array $serverParams = [],
        private array $cookieParams = [],
        private array $queryParams = [],
        private array $uploadedFiles = [],
        private mixed $parsedBody = null,
        private array $attributes = []
    ) {
        parent::__construct($method, $uri, $headers, $body, $version);
    }

    /**
     * Crea una nueva instancia de ServerRequest a partir de las variables globales.
     *
     * @param array|null $server Parámetros del servidor.
     * @param array|null $get Parámetros de consulta.
     * @param array|null $post Parámetros POST.
     * @param array|null $cookie Parámetros de cookies.
     * @param array|null $files Archivos subidos.
     * @param mixed $body Cuerpo de la solicitud.
     * @return self
     */
    public static function fromGlobals(
        ?array $server = null,
        ?array $get = null,
        ?array $post = null,
        ?array $cookie = null,
        ?array $files = null,
        mixed $body = null
    ): self {
        return ServerRequestFactory::fromGlobals($server, $get, $post, $cookie, $files, $body);
    }

    /**
     * Obtiene los parámetros del servidor.
     *
     * @return array Parámetros del servidor.
     */
    public function getServerParams(): array
    {
        return $this->serverParams;
    }

    /**
     * Obtiene los parámetros de cookies.
     *
     * @return array Parámetros de cookies.
     */
    public function getCookieParams(): array
    {
        return $this->cookieParams;
    }

    /**
     * Devuelve una copia de la solicitud con los parámetros de cookies especificados.
     *
     * @param array $cookies Parámetros de cookies.
     * @return ServerRequestInterface Copia de la solicitud con los parámetros de cookies especificados.
     */
    public function withCookieParams(array $cookies): ServerRequestInterface
    {
        $clone = clone $this;
        $clone->cookieParams = $cookies;
        return $clone;
    }

    /**
     * Obtiene los parámetros de consulta.
     *
     * @return array Parámetros de consulta.
     */
    public function getQueryParams(): array
    {
        return $this->queryParams;
    }

    /**
     * Devuelve una copia de la solicitud con los parámetros de consulta especificados.
     *
     * @param array $query Parámetros de consulta.
     * @return ServerRequestInterface Copia de la solicitud con los parámetros de consulta especificados.
     */
    public function withQueryParams(array $query): ServerRequestInterface
    {
        $clone = clone $this;
        $clone->queryParams = $query;
        return $clone;
    }

    /**
     * Obtiene los archivos subidos.
     *
     * @return array Archivos subidos.
     */
    public function getUploadedFiles(): array
    {
        return $this->uploadedFiles;
    }

    /**
     * Devuelve una copia de la solicitud con los archivos subidos especificados.
     *
     * @param array $uploadedFiles Archivos subidos.
     * @return ServerRequestInterface Copia de la solicitud con los archivos subidos especificados.
     */
    public function withUploadedFiles(array $uploadedFiles): ServerRequestInterface
    {
        $clone = clone $this;
        $clone->uploadedFiles = $uploadedFiles;
        return $clone;
    }

    /**
     * Obtiene el cuerpo analizado de la solicitud.
     *
     * @return mixed Cuerpo analizado de la solicitud.
     */
    public function getParsedBody()
    {
        return $this->parsedBody;
    }

    /**
     * Devuelve una copia de la solicitud con el cuerpo analizado especificado.
     *
     * @param mixed $data Cuerpo analizado de la solicitud.
     * @return ServerRequestInterface Copia de la solicitud con el cuerpo analizado especificado.
     */
    public function withParsedBody($data): ServerRequestInterface
    {
        $clone = clone $this;
        $clone->parsedBody = $data;
        return $clone;
    }

    /**
     * Obtiene todos los atributos de la solicitud.
     *
     * @return array Todos los atributos de la solicitud.
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    /**
     * Obtiene un atributo específico de la solicitud.
     *
     * @param string $name Nombre del atributo a obtener.
     * @param mixed $default
     * @return mixed Valor del atributo o el valor por defecto si no existe.
     */
    public function getAttribute(string $name, $default = null)
    {
        return $this->attributes[$name] ?? $default;
    }

    /**
     * Devuelve una copia de la solicitud con el atributo especificado.
     *
     * @param string $name Nombre del atributo a establecer.
     * @param mixed $value Valor del atributo a establecer.
     * @return ServerRequestInterface Copia de la solicitud con el atributo especificado.
     */
    public function withAttribute(string $name, $value): ServerRequestInterface
    {
        $clone = clone $this;
        $clone->attributes[$name] = $value;
        return $clone;
    }

    /**
     * Devuelve una copia de la solicitud sin el atributo especificado.
     *
     * @param string $name Nombre del atributo a eliminar.
     * @return ServerRequestInterface Copia de la solicitud sin el atributo especificado.
     */
    public function withoutAttribute(string $name): ServerRequestInterface
    {
        $clone = clone $this;
        unset($clone->attributes[$name]);
        return $clone;
    }
}
