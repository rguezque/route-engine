<?php

declare(strict_types=1);

namespace RouteEngine\Http;

use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\StreamInterface;

trait MessageTrait
{
    private string $protocolVersion = '1.1';

    /** @var array<string, string[]> */
    private array $headers = [];

    /** @var array<string, string> */
    private array $headerNames = [];

    private ?StreamInterface $body = null;

    /**
     * Obtiene la versión del protocolo HTTP.
     *
     * @return string
     */
    public function getProtocolVersion(): string
    {
        return $this->protocolVersion;
    }

    /**
     * Devuelve una copia del mensaje con la versión del protocolo HTTP especificada.
     *
     * @param string $version
     * @return MessageInterface
     */
    public function withProtocolVersion(string $version): MessageInterface
    {
        $clone = clone $this;
        $clone->protocolVersion = $version;
        return $clone;
    }

    /**
     * Obtiene todos los encabezados del mensaje.
     *
     * @return array<string, string[]>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * Verifica si el mensaje tiene un encabezado específico.
     *
     * @param string $name
     * @return bool
     */
    public function hasHeader(string $name): bool
    {
        return isset($this->headerNames[strtolower($name)]);
    }

    /**
     * Obtiene los valores de un encabezado específico.
     *
     * @param string $name
     * @return string[]
     */
    public function getHeader(string $name): array
    {
        $key = strtolower($name);
        return isset($this->headerNames[$key]) ? $this->headers[$this->headerNames[$key]] : [];
    }

    /**
     * Obtiene los valores de un encabezado específico como una cadena separada por comas.
     *
     * @param string $name
     * @return string
     */
    public function getHeaderLine(string $name): string
    {
        return implode(', ', $this->getHeader($name));
    }

    /**
     * Devuelve una copia del mensaje con el encabezado especificado.
     *
     * @param string $name
     * @param string|string[] $value
     * @return MessageInterface
     */
    public function withHeader(string $name, $value): MessageInterface
    {
        $values = $this->normalizeHeaderValue($value);
        $key = strtolower($name);
        $clone = clone $this;
        if (isset($clone->headerNames[$key])) {
            unset($clone->headers[$clone->headerNames[$key]]);
        }
        $clone->headerNames[$key] = $name;
        $clone->headers[$name] = $values;
        return $clone;
    }

    /**
     * Devuelve una copia del mensaje con el encabezado especificado agregado.
     *
     * @param string $name
     * @param string|string[] $value
     * @return MessageInterface
     */
    public function withAddedHeader(string $name, $value): MessageInterface
    {
        $values = $this->normalizeHeaderValue($value);
        $key = strtolower($name);
        $clone = clone $this;
        if (isset($clone->headerNames[$key])) {
            $original = $clone->headerNames[$key];
            $clone->headers[$original] = [...$clone->headers[$original], ...$values];
        } else {
            $clone->headerNames[$key] = $name;
            $clone->headers[$name] = $values;
        }
        return $clone;
    }

    /**
     * Devuelve una copia del mensaje sin el encabezado especificado.
     *
     * @param string $name
     * @return MessageInterface
     */
    public function withoutHeader(string $name): MessageInterface
    {
        $key = strtolower($name);
        if (!isset($this->headerNames[$key])) {
            return clone $this;
        }
        $clone = clone $this;
        unset($clone->headers[$clone->headerNames[$key]], $clone->headerNames[$key]);
        return $clone;
    }

    /**
     * Obtiene el cuerpo del mensaje.
     *
     * @return StreamInterface
     */
    public function getBody(): StreamInterface
    {
        return $this->body ??= new Stream('');
    }

    /**
     * Devuelve una copia del mensaje con el cuerpo especificado.
     *
     * @param StreamInterface $body
     * @return MessageInterface
     */
    public function withBody(StreamInterface $body): MessageInterface
    {
        $clone = clone $this;
        $clone->body = $body;
        return $clone;
    }

    /**
     * Normaliza los valores de un encabezado a un array de cadenas.
     *
     * @param mixed $value
     * @return string[]
     */
    /** @return string[] */
    private function normalizeHeaderValue(mixed $value): array
    {
        $items = is_array($value) ? $value : [$value];
        return array_map(static fn($v): string => trim((string) $v), $items);
    }

    /**
     * Inicializa los encabezados del mensaje.
     *
     * @param array<string, string|string[]> $headers
     */
    private function initHeaders(array $headers): void
    {
        foreach ($headers as $name => $value) {
            $key = strtolower((string) $name);
            $this->headerNames[$key] = (string) $name;
            $this->headers[(string) $name] = $this->normalizeHeaderValue($value);
        }
    }
}
