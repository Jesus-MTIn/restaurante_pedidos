<?php

namespace App\Services;

use App\Contracts\PublicadorMensajes;
use App\Models\Pedido;
use App\Models\ProcesamientoMensaje;
use App\Services\Mensajeria\ProcesadorNotificacionPedido;
use Illuminate\Support\Str;
use Throwable;

class NotificacionPedidoService
{
    public function __construct(
        private PublicadorMensajes $publicador,
        private ProcesadorNotificacionPedido $procesador
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function solicitarAsincrona(Pedido $pedido, ?string $correlationId = null): array
    {
        $correlationId = $this->resolverCorrelationId($correlationId);
        $messageId = (string) Str::uuid();

        $mensaje = [
            'message_id' => $messageId,
            'correlation_id' => $correlationId,
            'tipo' => 'pedido.notificacion_solicitada',
            'ocurrido_en' => now()->utc()->toIso8601String(),
            'payload' => [
                'pedido_id' => $pedido->id,
                'estado' => $pedido->estado,
            ],
        ];

        $registro = ProcesamientoMensaje::create([
            'message_id' => $messageId,
            'correlation_id' => $correlationId,
            'pedido_id' => $pedido->id,
            'tipo_evento' => $mensaje['tipo'],
            'estado_procesamiento' => ProcesamientoMensaje::ESTADO_PENDIENTE,
            'fecha_publicacion' => now(),
        ]);

        try {
            $this->publicador->publicar($mensaje);
        } catch (Throwable $e) {
            $registro->estado_procesamiento = ProcesamientoMensaje::ESTADO_FALLIDO;
            $registro->fecha_finalizacion = now();
            $registro->error = $e->getMessage();
            $registro->save();

            throw $e;
        }

        return [
            'message_id' => $messageId,
            'correlation_id' => $correlationId,
            'estado' => ProcesamientoMensaje::ESTADO_PENDIENTE,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function procesarSincrona(Pedido $pedido, ?string $correlationId = null): array
    {
        $correlationId = $this->resolverCorrelationId($correlationId);
        $messageId = (string) Str::uuid();

        $mensaje = [
            'message_id' => $messageId,
            'correlation_id' => $correlationId,
            'tipo' => 'pedido.notificacion_solicitada',
            'ocurrido_en' => now()->utc()->toIso8601String(),
            'payload' => [
                'pedido_id' => $pedido->id,
                'estado' => $pedido->estado,
            ],
        ];

        $registro = ProcesamientoMensaje::create([
            'message_id' => $messageId,
            'correlation_id' => $correlationId,
            'pedido_id' => $pedido->id,
            'tipo_evento' => $mensaje['tipo'],
            'estado_procesamiento' => ProcesamientoMensaje::ESTADO_PENDIENTE,
            'fecha_publicacion' => now(),
        ]);

        $inicio = microtime(true);

        try {
            $this->procesador->procesar($mensaje, $registro);
            $duracionMs = (int) round((microtime(true) - $inicio) * 1000);

            return [
                'message_id' => $messageId,
                'correlation_id' => $correlationId,
                'estado' => ProcesamientoMensaje::ESTADO_COMPLETADO,
                'duracion_ms' => $duracionMs,
            ];
        } catch (Throwable $e) {
            $duracionMs = (int) round((microtime(true) - $inicio) * 1000);

            return [
                'message_id' => $messageId,
                'correlation_id' => $correlationId,
                'estado' => ProcesamientoMensaje::ESTADO_FALLIDO,
                'duracion_ms' => $duracionMs,
                'error' => $e->getMessage(),
            ];
        }
    }

    public function obtenerEstado(string $correlationId): ?ProcesamientoMensaje
    {
        return ProcesamientoMensaje::where('correlation_id', $correlationId)
            ->latest('id')
            ->first();
    }

    private function resolverCorrelationId(?string $correlationId): string
    {
        $correlationId = trim((string) $correlationId);

        return $correlationId !== '' ? $correlationId : (string) Str::uuid();
    }
}
