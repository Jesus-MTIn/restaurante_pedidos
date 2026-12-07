<?php

namespace App\Console\Commands;

use App\Services\Mensajeria\Consumidores\PedidoCreadoConsumer;

class MensajesConsumirPedidosCreados extends ConsumirColaEnrutamiento
{
    protected $signature = 'mensajes:consumir-pedidos-creados {--once : Procesa un solo mensaje y termina}';

    protected $description = 'Consume pedidos.creados y registra nuevos pedidos para preparacion';

    protected function cola(): string
    {
        return 'pedidos.creados';
    }

    protected function nombreConsumidor(): string
    {
        return PedidoCreadoConsumer::NOMBRE;
    }

    protected function tipoEsperado(): ?string
    {
        return PedidoCreadoConsumer::TIPO;
    }

    protected function procesarMensaje(array $mensaje): void
    {
        app(PedidoCreadoConsumer::class)->procesar($mensaje);
    }
}
