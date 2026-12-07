<?php

namespace App\Services\Mensajeria\Consumidores;

use App\Models\MensajeEnrutamiento;
use App\Models\Pedido;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class PedidoConfirmadoConsumer
{
    public const NOMBRE = 'PedidoConfirmadoConsumer';
    public const TIPO = 'pedido.confirmado';

    /**
     * @param  array<string, mixed>  $mensaje
     */
    public function procesar(array $mensaje): void
    {
        if (($mensaje['tipo'] ?? null) !== self::TIPO) {
            throw new RuntimeException('PedidoConfirmadoConsumer recibio un tipo de mensaje inesperado.');
        }

        $pedido = Pedido::find($mensaje['datos']['pedido_id'] ?? null);
        if (! $pedido) {
            throw new RuntimeException('El pedido asociado al mensaje no existe.');
        }

        $registro = MensajeEnrutamiento::where('message_id', $mensaje['id'] ?? null)->first();

        if ($registro && $registro->estado === MensajeEnrutamiento::ESTADO_PROCESADO) {
            Log::info('consumidor.idempotente', [
                'consumidor' => self::NOMBRE,
                'message_id' => $mensaje['id'] ?? null,
                'correlation_id' => $mensaje['correlation_id'] ?? null,
                'tipo' => $mensaje['tipo'],
                'resultado' => 'omitido_por_idempotencia',
            ]);

            return;
        }

        $resultado = "Pedido {$pedido->codigo} confirmado y disponible para preparacion. Estado observado: {$pedido->estado}.";

        if ($registro) {
            $registro->estado = MensajeEnrutamiento::ESTADO_PROCESADO;
            $registro->consumidor = self::NOMBRE;
            $registro->resultado_procesamiento = $resultado;
            $registro->fecha_procesamiento = now();
            $registro->error = null;
            $registro->save();
        }

        Log::info('consumidor.mensaje_procesado', [
            'consumidor' => self::NOMBRE,
            'message_id' => $mensaje['id'] ?? null,
            'correlation_id' => $mensaje['correlation_id'] ?? null,
            'tipo' => $mensaje['tipo'],
            'pedido_id' => $pedido->id,
            'resultado' => $resultado,
        ]);
    }
}
