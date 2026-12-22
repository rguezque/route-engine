<?php

declare(strict_types=1);

namespace Core\Http;

use Psr\Http\Message\ResponseInterface;

/**
 * Emisor PSR-7 con soporte para múltiples cabeceras, HEAD/204/304 y streaming.
 */
final class Psr7Emitter
{
    /** Tamaño del chunk para la emisión del cuerpo de la respuesta. */
    private const int CHUNK_SIZE = 8192;

    /**
     * Constructor de la clase Psr7Emitter.
     *
     * @param int $chunkSize Tamaño del chunk para la emisión del cuerpo de la respuesta.
     */
    public function __construct(private int $chunkSize = self::CHUNK_SIZE)
    {
    }

    /**
     * Emite la respuesta HTTP incluyendo cabeceras, línea de estado y cuerpo.
     * 
     * @param ResponseInterface $response La respuesta HTTP a emitir.
     * @param bool $withoutBody Indica si se debe omitir la emisión del cuerpo de la respuesta.
     * @return void
     */
    public function emit(ResponseInterface $response, bool $withoutBody = false): void
    {
        $this->emitHeaders($response);
        $this->emitStatusLine($response);

        if ($withoutBody || $this->isEmptyStatus($response->getStatusCode())) {
            return;
        }

        $body = $response->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }

        while (!$body->eof()) {
            $chunk = $body->read($this->chunkSize);
            if ($chunk === '') {
                break;
            }
            echo $chunk;
        }

        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
    }

    /**
     * Emite la línea de estado HTTP.
     * 
     * @param ResponseInterface $response La respuesta HTTP de la cual emitir la línea de estado.
     * @return void
     */
    private function emitStatusLine(ResponseInterface $response): void
    {
        $statusCode = $response->getStatusCode();
        $reasonPhrase = $response->getReasonPhrase();
        $protocolVersion = $response->getProtocolVersion();

        header(
            sprintf(
                'HTTP/%s %d%s',
                $protocolVersion,
                $statusCode,
                $reasonPhrase !== '' ? ' ' . $reasonPhrase : '',
            ),
            true,
            $statusCode,
        );
    }

    /**
     * Emite las cabeceras HTTP de la respuesta.
     * 
     * @param ResponseInterface $response La respuesta HTTP de la cual emitir las cabeceras.
     * @return void
     */
    private function emitHeaders(ResponseInterface $response): void
    {
        $statusCode = $response->getStatusCode();

        foreach ($response->getHeaders() as $name => $values) {
            $name = (string) $name;
            $replace = strcasecmp($name, 'Set-Cookie') !== 0;
            foreach ($values as $value) {
                header(sprintf('%s: %s', $name, $value), $replace, $statusCode);
                $replace = false;
            }
        }
    }

    /**
     * Determina si el código de estado HTTP indica una respuesta sin cuerpo.
     * 
     * @param int $statusCode El código de estado HTTP.
     * @return bool Verdadero si el código de estado indica una respuesta sin cuerpo, falso en caso contrario.
     */
    private function isEmptyStatus(int $statusCode): bool
    {
        return in_array($statusCode, [204, 304], true);
    }
}
