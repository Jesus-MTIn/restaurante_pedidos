<?php

namespace App\Contracts;

interface PublicadorMensajes
{
    /**
     * @param array<string, mixed> $mensaje
     */
    public function publicar(array $mensaje): void;
}
