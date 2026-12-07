<?php

namespace App\Services\Mensajeria\Consumidores;

use App\Models\MensajeEnrutamiento;
use App\Models\Pedido;
use Illuminate\Support\Facades\Log;

class MensajeNoEnrutableConsumer
{
    public const NOMBRE = 'MensajeNoEnrutableConsumer';

    /**
     * No procesa logica de negocio: deja constancia para revision manual.
     *
     * @param  array<string, mixed>  $mensaje
     */
    public function procesar(array $mensaje): void
    {
        $registro = MensajeEnrutamiento::where('message_id', $mensaje['id'] ?? null)->first();
        $pedido = Pedido::find($mensaje['datos']['pedido_id'] ?? null);

        $resultado = sprintf(
            "Mensaje con tipo '%s' enviado a revision manual; no fue procesado por consumidores de negocio.%s",
            $mensaje['tipo'] ?? 'desconocido',
            $pedido ? " Pedido observado: {$pedido->codigo}." : ''
        );

        if ($registro) {
            $registro->estado = MensajeEnrutamiento::ESTADO_EN_REVISION;
            $registro->consumidor = self::NOMBRE;
            $registro->resultado_procesamiento = $resultado;
            $registro->fecha_procesamiento = now();
            $registro->error = null;
            $registro->save();
        }

        Log::warning('consumidor.mensaje_no_enrutable', [
            'consumidor' => self::NOMBRE,
            'message_id' => $mensaje['id'] ?? null,
            'correlation_id' => $mensaje['correlation_id'] ?? null,
            'tipo' => $mensaje['tipo'] ?? null,
            'resultado' => $resultado,
        ]);
    }
}
