<?php

declare(strict_types=1);

namespace RouteEngine\Http;

use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UriInterface;

class Request implements RequestInterface
{
    use MessageTrait;

    /** Método HTTP de la solicitud */
    private string $method;

    /** Target de la solicitud (request target) */
    private ?string $requestTarget = null;

    /** URI de la solicitud */
    private UriInterface $uri;

    /**
     * Constructor de la solicitud HTTP.
     *
     * @param string $method Método HTTP.
     * @param string|UriInterface $uri URI de la solicitud.
     * @param array $headers Encabezados de la solicitud.
     * @param string|StreamInterface|null $body Cuerpo de la solicitud.
     * @param string $version Versión del protocolo HTTP.
     */
    public function __construct(
        string $method,
        string|UriInterface $uri,
        array $headers = [],
        string|StreamInterface|null $body = null,
        string $version = '1.1'
    ) {
        $this->method = strtoupper($method);
        $this->uri = $uri instanceof UriInterface ? $uri : new Uri($uri);
        $this->protocolVersion = $version;
        $this->initHeaders($headers);

        if ($body !== null) {
            $this->body = $body instanceof StreamInterface ? $body : new Stream($body);
        }

        if (!$this->hasHeader('Host') && $this->uri->getHost() !== '') {
            $this->initHeaders(['Host' => $this->uri->getAuthority()]);
        }
    }

    /**
     * Obtiene el target de la solicitud (request target).
     *
     * @return string
     */
    public function getRequestTarget(): string
    {
        if ($this->requestTarget !== null) {
            return $this->requestTarget;
        }
        $target = $this->uri->getPath() ?: '/';
        if ($this->uri->getQuery() !== '') {
            $target .= '?' . $this->uri->getQuery();
        }
        return $target;
    }

    /**
     * Devuelve una copia de la solicitud con el target especificado.
     *
     * @param string $requestTarget
     * @return RequestInterface
     */
    public function withRequestTarget(string $requestTarget): RequestInterface
    {
        $clone = clone $this;
        $clone->requestTarget = $requestTarget;
        return $clone;
    }

    /**
     * Obtiene el método HTTP de la solicitud.
     *
     * @return string
     */
    public function getMethod(): string
    {
        return $this->method;
    }

    /**
     * Devuelve una copia de la solicitud con el método HTTP especificado.
     *
     * @param string $method
     * @return RequestInterface
     */
    public function withMethod(string $method): RequestInterface
    {
        $clone = clone $this;
        $clone->method = strtoupper($method);
        return $clone;
    }

    /**
     * Obtiene la URI de la solicitud.
     *
     * @return UriInterface
     */
    public function getUri(): UriInterface
    {
        return $this->uri;
    }

    /**
     * Devuelve una copia de la solicitud con la URI especificada.
     *
     * @param UriInterface $uri
     * @param bool $preserveHost
     * @return RequestInterface
     */
    public function withUri(UriInterface $uri, bool $preserveHost = false): RequestInterface
    {
        $clone = clone $this;
        $clone->uri = $uri;

        if (!$preserveHost && $uri->getHost() !== '') {
            $clone = $clone->withHeader('Host', $uri->getAuthority());
        } elseif ($preserveHost && ($uri->getHost() === '' || !$clone->hasHeader('Host')) && $uri->getHost() !== '') {
            $clone = $clone->withHeader('Host', $uri->getAuthority());
        }
        return $clone;
    }
}
