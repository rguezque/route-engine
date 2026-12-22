<?php

declare(strict_types=1);

namespace RouteEngine\Http;

use InvalidArgumentException;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Throwable;

final class Stream implements StreamInterface
{
    /** @var resource|null */
    private $resource;

    /** Constructor del stream.
     *
     * @param resource|string|null $resource Recurso del stream o contenido inicial.
     */
    public function __construct($resource = null)
    {
        if (is_string($resource)) {
            $handle = fopen('php://temp', 'r+');
            fwrite($handle, $resource);
            rewind($handle);
            $resource = $handle;
        }

        if ($resource !== null && !is_resource($resource)) {
            throw new InvalidArgumentException('El recurso del stream no es válido.');
        }

        $this->resource = $resource;
    }

    /** Destructor del stream. */
    public function __destruct()
    {
        $this->close();
    }

    /** Convierte el stream a una cadena.
     *
     * @return string Contenido del stream.
     */
    public function __toString(): string
    {
        try {
            if ($this->isSeekable()) {
                $this->rewind();
            }
            return $this->getContents();
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Cierra el stream y libera el recurso asociado.
     *
     * @return void
     */
    public function close(): void
    {
        if (is_resource($this->resource)) {
            fclose($this->resource);
        }
        $this->resource = null;
    }

    /**
     * Separa el recurso del stream y lo devuelve.
     *
     * @return resource|null Recurso separado o null si no hay recurso.
     */
    public function detach()
    {
        $resource = $this->resource;
        $this->resource = null;
        return $resource;
    }

    /** Obtiene el tamaño del stream.
     *
     * @return int|null Tamaño del stream o null si no se puede determinar.
     */
    public function getSize(): ?int
    {
        if (!is_resource($this->resource)) {
            return null;
        }
        $stats = fstat($this->resource);
        return $stats['size'] ?? null;
    }

    /** Obtiene la posición actual del puntero del stream.
     *
     * @return int Posición actual del puntero.
     * @throws RuntimeException Si no se puede obtener la posición.
     */
    public function tell(): int
    {
        if (!is_resource($this->resource)) {
            throw new RuntimeException('Stream cerrado.');
        }
        $pos = ftell($this->resource);
        if ($pos === false) {
            throw new RuntimeException('No se pudo obtener la posición.');
        }
        return $pos;
    }

    /** Comprueba si se ha alcanzado el final del stream.
     *
     * @return bool True si se ha alcanzado el final del stream, false en caso contrario.
     */
    public function eof(): bool
    {
        return !is_resource($this->resource) || feof($this->resource);
    }

    /** Comprueba si el stream es buscable.
     *
     * @return bool True si el stream es buscable, false en caso contrario.
     */
    public function isSeekable(): bool
    {
        if (!is_resource($this->resource)) {
            return false;
        }
        return (bool) stream_get_meta_data($this->resource)['seekable'];
    }

    /** Mueve el puntero del stream a una posición específica.
     *
     * @param int $offset Desplazamiento desde el origen especificado por $whence.
     * @param int $whence Punto de referencia para el desplazamiento.
     * @return void
     * @throws RuntimeException Si el stream no permite seek o ocurre un error.
     */
    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        if (!is_resource($this->resource) || !$this->isSeekable()) {
            throw new RuntimeException('El stream no permite seek.');
        }
        if (fseek($this->resource, $offset, $whence) !== 0) {
            throw new RuntimeException('Error al hacer seek.');
        }
    }

    /** Rebobina el stream al inicio.
     *
     * @return void
     */
    public function rewind(): void
    {
        $this->seek(0);
    }

    /** Comprueba si el stream es escribible.
     *
     * @return bool True si el stream es escribible, false en caso contrario.
     */
    public function isWritable(): bool
    {
        if (!is_resource($this->resource)) {
            return false;
        }
        $mode = stream_get_meta_data($this->resource)['mode'];
        return strpbrk($mode, 'waxc+') !== false;
    }

    /** Escribe datos en el stream.
     *
     * @param string $string Datos a escribir.
     * @return int Número de bytes escritos.
     * @throws RuntimeException Si el stream no es escribible o ocurre un error.
     */
    public function write(string $string): int
    {
        if (!is_resource($this->resource) || !$this->isWritable()) {
            throw new RuntimeException('El stream no es escribible.');
        }
        $written = fwrite($this->resource, $string);
        if ($written === false) {
            throw new RuntimeException('Error al escribir en el stream.');
        }
        return $written;
    }

    /** Comprueba si el stream es legible.
     *
     * @return bool True si el stream es legible, false en caso contrario.
     */
    public function isReadable(): bool
    {
        if (!is_resource($this->resource)) {
            return false;
        }
        $mode = stream_get_meta_data($this->resource)['mode'];
        return strpbrk($mode, 'r+') !== false || str_contains($mode, 'w+') || str_contains($mode, 'a+');
    }

    /** Lee datos del stream.
     *
     * @param int $length Número de bytes a leer.
     * @return string Datos leídos del stream.
     * @throws RuntimeException Si el stream no es legible o ocurre un error.
     */
    public function read(int $length): string
    {
        if (!is_resource($this->resource) || !$this->isReadable()) {
            throw new RuntimeException('El stream no es legible.');
        }
        $data = fread($this->resource, $length);
        if ($data === false) {
            throw new RuntimeException('Error al leer el stream.');
        }
        return $data;
    }

    /** Obtiene el contenido restante del stream.
     *
     * @return string Contenido del stream.
     * @throws RuntimeException Si el stream no es legible o ocurre un error.
     */
    public function getContents(): string
    {
        if (!is_resource($this->resource) || !$this->isReadable()) {
            throw new RuntimeException('El stream no es legible.');
        }
        $data = stream_get_contents($this->resource);
        if ($data === false) {
            throw new RuntimeException('Error al obtener el contenido.');
        }
        return $data;
    }

    /**
     * Obtiene los metadatos del stream.
     *
     * @param string|null $key Clave específica de metadatos a obtener.
     * @return mixed Metadatos del stream o null si no existen.
     */
    public function getMetadata(?string $key = null)
    {
        if (!is_resource($this->resource)) {
            return $key === null ? [] : null;
        }
        $meta = stream_get_meta_data($this->resource);
        return $key === null ? $meta : ($meta[$key] ?? null);
    }
}
