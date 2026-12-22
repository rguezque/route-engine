<?php declare(strict_types = 1);

namespace RouteEngine\Http;

/**
 * Class HttpMethod
 *
 * Define los métodos HTTP soportados.
 */
final class HttpMethod
{
    /** HTTP `GET` method. */
    public const GET = 'GET';
    /** HTTP `POST` method. */
    public const POST = 'POST';
    /** HTTP `HEAD` method. */
    public const HEAD = 'HEAD';
    /** HTTP `PUT` method. */
    public const PUT = 'PUT';
    /** HTTP `PATCH` method. */
    public const PATCH = 'PATCH';
    /** HTTP `DELETE` method. */
    public const DELETE = 'DELETE';
    /** HTTP `OPTIONS` method. */
    public const OPTIONS = 'OPTIONS';
}
