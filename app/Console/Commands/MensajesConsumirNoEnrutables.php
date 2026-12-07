<?php

namespace App\Console\Commands;

use App\Services\Mensajeria\Consumidores\MensajeNoEnrutableConsumer;

class MensajesConsumirNoEnrutables extends ConsumirColaEnrutamiento
{
    protected $signature = 'mensajes:consumir-no-enrutables {--once : Procesa un solo mensaje y termina}';

    protected $description = 'Consume pedidos.no_enrutables y deja constancia para revision manual';

    protected function cola(): string
    {
        return 'pedidos.no_enrutables';
    }

    protected function nombreConsumidor(): string
    {
        return MensajeNoEnrutableConsumer::NOMBRE;
    }

    protected function tipoEsperado(): ?string
    {
        return null;
    }

    protected function procesarMensaje(array $mensaje): void
    {
        app(MensajeNoEnrutableConsumer::class)->procesar($mensaje);
    }
}
