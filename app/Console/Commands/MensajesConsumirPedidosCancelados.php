<?php

namespace App\Console\Commands;

use App\Services\Mensajeria\Consumidores\PedidoCanceladoConsumer;

class MensajesConsumirPedidosCancelados extends ConsumirColaEnrutamiento
{
    protected $signature = 'mensajes:consumir-pedidos-cancelados {--once : Procesa un solo mensaje y termina}';

    protected $description = 'Consume pedidos.cancelados y registra las cancelaciones';

    protected function cola(): string
    {
        return 'pedidos.cancelados';
    }

    protected function nombreConsumidor(): string
    {
        return PedidoCanceladoConsumer::NOMBRE;
    }

    protected function tipoEsperado(): ?string
    {
        return PedidoCanceladoConsumer::TIPO;
    }

    protected function procesarMensaje(array $mensaje): void
    {
        app(PedidoCanceladoConsumer::class)->procesar($mensaje);
    }
}
