<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Excepcion controlada para fallos de los servicios HTTP externos.
 *
 * No expone detalles internos al cliente; el controlador la traduce a HTTP 502.
 */
class ServicioExternoException extends RuntimeException
{
    public function __construct(
        public readonly string $servicio,
        public readonly string $tipo,
        public readonly ?int $codigoHttp = null,
        public readonly ?string $correlationId = null,
        string $message = 'Fallo del servicio externo',
        int $code = 0,
        ?\Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }
}
