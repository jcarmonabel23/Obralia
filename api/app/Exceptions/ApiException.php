<?php

namespace App\Exceptions;

use RuntimeException;

/** Error de negocio con código estable para el cliente: {"error": {"code": "...", "message": "..."}} */
class ApiException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 400,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public static function forbidden(string $message = 'No tiene permiso para esta acción.', string $code = 'FORBIDDEN'): self
    {
        return new self($code, $message, 403);
    }

    public static function notFound(string $message = 'Registro no encontrado.'): self
    {
        return new self('NOT_FOUND', $message, 404);
    }

    public static function conflict(string $code, string $message): self
    {
        return new self($code, $message, 409);
    }

    public static function unprocessable(string $code, string $message, array $details = []): self
    {
        return new self($code, $message, 422, $details);
    }
}
