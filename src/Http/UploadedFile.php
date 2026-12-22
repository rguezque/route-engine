<?php

declare(strict_types=1);

namespace RouteEngine\Http;

use Psr\Http\Message\StreamInterface;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

final class UploadedFile implements UploadedFileInterface
{
    /** Indica si el archivo ya fue movido. */
    private bool $moved = false;

    /** Stream asociado al archivo subido. */
    private ?StreamInterface $stream = null;

    /**
     * Constructor de la clase UploadedFile.
     *
     * @param string|StreamInterface $file Ruta del archivo o stream.
     * @param int|null $size Tamaño del archivo.
     * @param int $error Código de error de la subida.
     * @param string|null $clientFilename Nombre original del archivo.
     * @param string|null $clientMediaType Tipo MIME del archivo.
     */
    public function __construct(
        private string|StreamInterface $file,
        private ?int $size = null,
        private int $error = UPLOAD_ERR_OK,
        private ?string $clientFilename = null,
        private ?string $clientMediaType = null
    ) {
        if ($file instanceof StreamInterface) {
            $this->stream = $file;
        }
    }

    /**
     * Obtiene el stream asociado al archivo subido.
     *
     * @return StreamInterface Stream del archivo subido.
     * @throws RuntimeException Si el archivo ya fue movido o hubo un error en la subida.
     */
    public function getStream(): StreamInterface
    {
        if ($this->moved) {
            throw new RuntimeException('El archivo ya fue movido.');
        }
        if ($this->error !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Error en la subida del archivo.');
        }
        return $this->stream ??= new Stream(fopen((string) $this->file, 'r'));
    }

    /**
     * Mueve el archivo subido a una nueva ubicación.
     *
     * @param string $targetPath Ruta de destino.
     * @throws RuntimeException Si el archivo ya fue movido o hubo un error en la subida.
     */
    public function moveTo(string $targetPath): void
    {
        if ($this->moved) {
            throw new RuntimeException('El archivo ya fue movido.');
        }
        if ($this->error !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Error en la subida del archivo.');
        }

        if (is_string($this->file) && PHP_SAPI !== 'cli' && is_uploaded_file($this->file)) {
            if (!move_uploaded_file($this->file, $targetPath)) {
                throw new RuntimeException('No se pudo mover el archivo subido.');
            }
        } else {
            $source = $this->getStream();
            $target = fopen($targetPath, 'w');
            if ($target === false) {
                throw new RuntimeException('No se pudo abrir el destino.');
            }
            $source->rewind();
            while (!$source->eof()) {
                fwrite($target, $source->read(8192));
            }
            fclose($target);
        }

        $this->moved = true;
    }

    /**
     * Obtiene el tamaño del archivo subido.
     *
     * @return int|null Tamaño del archivo o null si no está disponible.
     */
    public function getSize(): ?int
    {
        return $this->size;
    }

    /**
     * Obtiene el código de error de la subida.
     *
     * @return int Código de error.
     */
    public function getError(): int
    {
        return $this->error;
    }

    /**
     * Obtiene el nombre original del archivo proporcionado por el cliente.
     *
     * @return string|null Nombre del archivo o null si no está disponible.
     */
    public function getClientFilename(): ?string
    {
        return $this->clientFilename;
    }

    /**
     * Obtiene el tipo MIME del archivo proporcionado por el cliente.
     *
     * @return string|null Tipo MIME o null si no está disponible.
     */
    public function getClientMediaType(): ?string
    {
        return $this->clientMediaType;
    }
}
