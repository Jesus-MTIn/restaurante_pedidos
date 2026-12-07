<?php

namespace App\Services\Mensajeria;

use App\Contracts\PublicadorEnrutado;

/**
 * Publicador no-op usado exclusivamente en el entorno de pruebas para que
 * la suite no dependa de un broker RabbitMQ levantado. Las pruebas que
 * verifican publicacion reemplazan este binding por un mock.
 */
class NullPublicadorEnrutado implements PublicadorEnrutado
{
    public function publicarEn(array $mensaje, string $exchange, string $routingKey): void
    {
        // Intencionalmente no publica nada.
    }
}
