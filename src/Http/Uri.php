<?php

declare(strict_types=1);

namespace RouteEngine\Http;

use Psr\Http\Message\UriInterface;
use InvalidArgumentException;

final class Uri implements UriInterface
{
    /** Esquema del URI (http, https, etc.). */
    private string $scheme = '';

    /** Información de usuario (usuario:contraseña) del URI. */
    private string $userInfo = '';

    /** Host del URI. */
    private string $host = '';

    /** Puerto del URI. */
    private ?int $port = null;

    /** Ruta del URI. */
    private string $path = '';

    /** Consulta del URI. */
    private string $query = '';

    /** Fragmento del URI. */
    private string $fragment = '';

    /**
     * Constructor de la clase Uri.
     *
     * @param string $uri URI inicial.
     */
    public function __construct(string $uri = '')
    {
        if ($uri === '') {
            return;
        }
        $parts = parse_url($uri);
        if ($parts === false) {
            throw new InvalidArgumentException("URI inválida: {$uri}");
        }

        $this->scheme = strtolower($parts['scheme'] ?? '');
        $this->host = strtolower($parts['host'] ?? '');
        $this->port = $this->normalizePort($parts['port'] ?? null);
        $this->path = $parts['path'] ?? '';
        $this->query = $parts['query'] ?? '';
        $this->fragment = $parts['fragment'] ?? '';

        $user = $parts['user'] ?? '';
        $pass = $parts['pass'] ?? '';
        $this->userInfo = $user !== '' ? ($pass !== '' ? "{$user}:{$pass}" : $user) : '';
    }

    /**
     * Obtiene el esquema del URI.
     *
     * @return string Esquema del URI.
     */
    public function getScheme(): string
    {
        return $this->scheme;
    }

    /**
     * Obtiene la autoridad del URI (usuario:contraseña@host:puerto).
     *
     * @return string Autoridad del URI.
     */
    public function getAuthority(): string
    {
        if ($this->host === '') {
            return '';
        }
        $authority = $this->userInfo !== '' ? "{$this->userInfo}@{$this->host}" : $this->host;
        return $this->port !== null ? "{$authority}:{$this->port}" : $authority;
    }

    /**
     * Obtiene la información de usuario del URI (usuario:contraseña).
     *
     * @return string Información de usuario.
     */
    public function getUserInfo(): string
    {
        return $this->userInfo;
    }
    /**
     * Obtiene el host del URI.
     *
     * @return string Host del URI.
     */
    public function getHost(): string
    {
        return $this->host;
    }
    /**
     * Obtiene el puerto del URI.
     *
     * @return int|null Puerto del URI o null si no está especificado.
     */
    public function getPort(): ?int
    {
        return $this->port;
    }
    /**
     * Obtiene la ruta del URI.
     *
     * @return string Ruta del URI.
     */
    public function getPath(): string
    {
        return $this->path;
    }

    /**
     * Obtiene la consulta del URI.
     *
     * @return string Consulta del URI.
     */
    public function getQuery(): string
    {
        return $this->query;
    }

    /**
     * Obtiene el fragmento del URI.
     *
     * @return string Fragmento del URI.
     */
    public function getFragment(): string
    {
        return $this->fragment;
    }

    /**
     * Establece el esquema del URI.

     * @param string $scheme Esquema del URI.
     * @return UriInterface Nueva instancia con el esquema establecido.
     */
    public function withScheme(string $scheme): UriInterface
    {
        $clone = clone $this;
        $clone->scheme = strtolower($scheme);
        $clone->port = $clone->normalizePort($clone->port);
        return $clone;
    }

    /**
     * Establece la información de usuario del URI.
     *
     * @param string $user Usuario.
     * @param string|null $password Contraseña opcional.
     * @return UriInterface Nueva instancia con la información de usuario establecida.
     */
    public function withUserInfo(string $user, ?string $password = null): UriInterface
    {
        $clone = clone $this;
        $clone->userInfo = $user !== '' ? ($password ? "{$user}:{$password}" : $user) : '';
        return $clone;
    }

    /**
     * Establece el host del URI.
     *
     * @param string $host Host del URI.
     * @return UriInterface Nueva instancia con el host establecido.
     */
    public function withHost(string $host): UriInterface
    {
        $clone = clone $this;
        $clone->host = strtolower($host);
        return $clone;
    }

    /**
     * Establece el puerto del URI.
     *
     * @param int|null $port Puerto del URI o null para eliminarlo.
     * @return UriInterface Nueva instancia con el puerto establecido.
     */
    public function withPort(?int $port): UriInterface
    {
        $clone = clone $this;
        $clone->port = $clone->normalizePort($port);
        return $clone;
    }

    /**
     * Establece la ruta del URI.

     * @param string $path Ruta del URI.
     * @return UriInterface Nueva instancia con la ruta establecida.
     */
    public function withPath(string $path): UriInterface
    {
        $clone = clone $this;
        $clone->path = $path;
        return $clone;
    }

    /**
     * Establece la consulta del URI.

     * @param string $query Consulta del URI.
     * @return UriInterface Nueva instancia con la consulta establecida.
     */
    public function withQuery(string $query): UriInterface
    {
        $clone = clone $this;
        $clone->query = ltrim($query, '?');
        return $clone;
    }

    /**
     * Establece el fragmento del URI.
     *
     * @param string $fragment Fragmento del URI.
     * @return UriInterface Nueva instancia con el fragmento establecido.
     */
    public function withFragment(string $fragment): UriInterface
    {
        $clone = clone $this;
        $clone->fragment = ltrim($fragment, '#');
        return $clone;
    }

    /**
     * Convierte el URI a una cadena.
     *
     * @return string URI completo como cadena.
     */
    public function __toString(): string
    {
        $uri = '';
        if ($this->scheme !== '') {
            $uri .= $this->scheme . ':';
        }
        $authority = $this->getAuthority();
        if ($authority !== '') {
            $uri .= '//' . $authority;
        }
        if ($this->path !== '') {
            $uri .= $authority !== '' && !str_starts_with($this->path, '/')
                ? '/' . $this->path
                : $this->path;
        }
        if ($this->query !== '') {
            $uri .= '?' . $this->query;
        }
        if ($this->fragment !== '') {
            $uri .= '#' . $this->fragment;
        }
        return $uri;
    }

    /**
     * Normaliza el puerto del URI.
     *
     * @param int|null $port Puerto del URI o null para eliminarlo.
     * @return int|null Puerto normalizado o null si es el puerto por defecto para el esquema.
     */
    private function normalizePort(?int $port): ?int
    {
        if ($port === null) {
            return null;
        }
        if (($this->scheme === 'http' && $port === 80) || ($this->scheme === 'https' && $port === 443)) {
            return null;
        }
        return $port;
    }
}
