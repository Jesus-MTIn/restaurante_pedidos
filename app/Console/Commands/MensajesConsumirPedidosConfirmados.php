<?php

namespace App\Console\Commands;

use App\Services\Mensajeria\Consumidores\PedidoConfirmadoConsumer;

class MensajesConsumirPedidosConfirmados extends ConsumirColaEnrutamiento
{
    protected $signature = 'mensajes:consumir-pedidos-confirmados {--once : Procesa un solo mensaje y termina}';

    protected $description = 'Consume pedidos.confirmados y registra pedidos listos para preparacion';

    protected function cola(): string
    {
        return 'pedidos.confirmados';
    }

    protected function nombreConsumidor(): string
    {
        return PedidoConfirmadoConsumer::NOMBRE;
    }

    protected function tipoEsperado(): ?string
    {
        return PedidoConfirmadoConsumer::TIPO;
    }

    protected function procesarMensaje(array $mensaje): void
    {
        app(PedidoConfirmadoConsumer::class)->procesar($mensaje);
    }
}
