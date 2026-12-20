<?php

declare(strict_types=1);

namespace Core\Http;

use Psr\Http\Message\ResponseInterface;

/**
 * Emisor PSR-7 con soporte para múltiples cabeceras, HEAD/204/304 y streaming.
 */
final class Psr7Emitter
{
    private const int CHUNK_SIZE = 8192;

    /**
     * @param ResponseInterface $response
     * @param bool $withoutBody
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
            $chunk = $body->read(self::CHUNK_SIZE);
            if ($chunk === '') {
                break;
            }
            echo $chunk;
        }

        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
    }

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

    private function isEmptyStatus(int $statusCode): bool
    {
        return in_array($statusCode, [204, 304], true);
    }
}
