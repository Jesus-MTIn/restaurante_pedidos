<?php

namespace App\Services\Mensajeria;

use App\Models\ProcesamientoMensaje;
use Illuminate\Support\Facades\Log;

class ProcesadorNotificacionPedido
{
    public function procesar(array $mensaje, ?ProcesamientoMensaje $registro = null): void
    {
        $this->validarMensaje($mensaje);

        $messageId = $mensaje['message_id'];
        $correlationId = $mensaje['correlation_id'];

        if ($registro === null) {
            $registro = ProcesamientoMensaje::firstOrNew(['message_id' => $messageId]);
            if (! $registro->exists) {
                $registro->correlation_id = $correlationId;
                $registro->pedido_id = $mensaje['payload']['pedido_id'] ?? null;
                $registro->tipo_evento = $mensaje['tipo'];
                $registro->estado_procesamiento = ProcesamientoMensaje::ESTADO_PENDIENTE;
                $registro->fecha_publicacion = isset($mensaje['ocurrido_en'])
                    ? \Carbon\Carbon::parse($mensaje['ocurrido_en'])
                    : now();
            }
        }

        // Idempotencia: si ya se completó, no reprocesar.
        if ($registro->estado_procesamiento === ProcesamientoMensaje::ESTADO_COMPLETADO) {
            Log::info('Mensaje ya procesado (idempotencia)', [
                'message_id' => $messageId,
                'correlation_id' => $correlationId,
            ]);
            return;
        }

        $registro->estado_procesamiento = ProcesamientoMensaje::ESTADO_PROCESANDO;
        $registro->fecha_inicio = now();
        $registro->save();

        Log::info('Inicio procesamiento de notificación', [
            'message_id' => $messageId,
            'correlation_id' => $correlationId,
            'pedido_id' => $registro->pedido_id,
        ]);

        try {
            $delayMs = (int) config('rabbitmq.processing_delay_ms', 0);
            if ($delayMs > 0) {
                usleep($delayMs * 1000);
            }

            // Simulación verificable de notificación (sin envío real de correo).
            $pedidoId = $registro->pedido_id;
            $estado = $mensaje['payload']['estado'] ?? 'desconocido';

            Log::info('Notificación simulada registrada', [
                'message_id' => $messageId,
                'correlation_id' => $correlationId,
                'pedido_id' => $pedidoId,
                'estado' => $estado,
            ]);

            $registro->estado_procesamiento = ProcesamientoMensaje::ESTADO_COMPLETADO;
            $registro->fecha_finalizacion = now();
            $registro->error = null;
            $registro->save();
        } catch (\Throwable $e) {
            $registro->estado_procesamiento = ProcesamientoMensaje::ESTADO_FALLIDO;
            $registro->fecha_finalizacion = now();
            $registro->error = $e->getMessage();
            $registro->save();

            throw $e;
        }
    }

    private function validarMensaje(array $mensaje): void
    {
        foreach (['message_id', 'correlation_id', 'tipo', 'ocurrido_en', 'payload'] as $campo) {
            if (! array_key_exists($campo, $mensaje)) {
                throw new \InvalidArgumentException("Campo requerido ausente: {$campo}");
            }
        }

        if (! is_array($mensaje['payload'])) {
            throw new \InvalidArgumentException('El payload debe ser un objeto/array.');
        }

        if (! isset($mensaje['payload']['pedido_id'])) {
            throw new \InvalidArgumentException('payload.pedido_id es requerido.');
        }
    }
}
