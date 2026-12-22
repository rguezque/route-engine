<?php

declare(strict_types=1);

namespace RouteEngine\Http;

use InvalidArgumentException;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\StreamInterface;
use RuntimeException;

final class StreamFactory implements StreamFactoryInterface
{
    /**
     * Crea un nuevo stream a partir del contenido proporcionado.
     *
     * @param string $content Contenido inicial del stream.
     * @return StreamInterface Nuevo stream con el contenido especificado.
     */
    public function createStream(string $content = ''): StreamInterface
    {
        $handle = fopen('php://temp', 'r+');
        if ($handle === false) {
            throw new RuntimeException('No se pudo abrir php://temp.');
        }

        if ($content !== '') {
            fwrite($handle, $content);
            rewind($handle);
        }

        return new Stream($handle);
    }

    /**
     * Crea un nuevo stream a partir de un archivo.
     *
     * @param string $filename Ruta del archivo.
     * @param string $mode Modo de apertura del archivo.
     * @return StreamInterface Nuevo stream con el contenido del archivo.
     */
    public function createStreamFromFile(string $filename, string $mode = 'r'): StreamInterface
    {
        if ($filename === '') {
            throw new InvalidArgumentException('La ruta del archivo no puede estar vacía.');
        }

        $handle = @fopen($filename, $mode);
        if ($handle === false) {
            throw new RuntimeException("No se pudo abrir el archivo '{$filename}' con modo '{$mode}'.");
        }

        return new Stream($handle);
    }

    /**
     * Crea un nuevo stream a partir de un recurso PHP existente.
     *
     * @param resource $resource Recurso PHP válido.
     * @return StreamInterface Nuevo stream basado en el recurso proporcionado.
     */
    public function createStreamFromResource($resource): StreamInterface
    {
        if (!is_resource($resource)) {
            throw new InvalidArgumentException('El parámetro debe ser un recurso PHP válido.');
        }

        return new Stream($resource);
    }
}
