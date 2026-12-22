<?php

declare(strict_types=1);

namespace RouteEngine\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

final class Response implements ResponseInterface
{
    use MessageTrait;

    /**
     * Constructor de la respuesta HTTP.
     *
     * @param int $statusCode Código de estado HTTP.
     * @param array $headers Encabezados de la respuesta.
     * @param string|StreamInterface|null $body Cuerpo de la respuesta.
     * @param string $version Versión del protocolo HTTP.
     * @param string $reasonPhrase Frase de razón del estado HTTP.
     */
    public function __construct(
        private int $statusCode = 200,
        array $headers = [],
        string|StreamInterface|null $body = null,
        string $version = '1.1',
        private string $reasonPhrase = ''
    ) {
        $this->protocolVersion = $version;
        $this->initHeaders($headers);
        if ($body !== null) {
            $this->body = $body instanceof StreamInterface ? $body : new Stream($body);
        }
    }

    /**
     * Obtiene el código de estado HTTP de la respuesta.
     *
     * @return int
     */
    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    /**
     * Obtiene la frase de razón del estado HTTP de la respuesta.
     *
     * @return string
     */
    public function getReasonPhrase(): string
    {
        return $this->reasonPhrase;
    }

    /**
     * Devuelve una copia de la respuesta con el código de estado y la frase de razón especificados.
     *
     * @param int $code
     * @param string $reasonPhrase
     * @return ResponseInterface
     */
    public function withStatus(int $code, string $reasonPhrase = ''): ResponseInterface
    {
        $clone = clone $this;
        $clone->statusCode = $code;
        $clone->reasonPhrase = $reasonPhrase;
        return $clone;
    }
}
