<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Pedido;
use App\Services\NotificacionPedidoService;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificacionPedidoController extends Controller
{
    use ApiResponse;

    public function __construct(private NotificacionPedidoService $servicio)
    {
    }

    public function asincrona(Request $request, int $id): JsonResponse
    {
        $pedido = Pedido::findOrFail($id);

        $validated = $request->validate([
            'correlation_id' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            $resultado = $this->servicio->solicitarAsincrona($pedido, $validated['correlation_id'] ?? null);
        } catch (\Throwable $e) {
            return $this->errorResponse('No se pudo publicar la notificación en el broker.', ['broker' => [$e->getMessage()]], 503);
        }

        return $this->successResponse($resultado, 'Notificación aceptada para procesamiento', 202);
    }

    public function sincrona(Request $request, int $id): JsonResponse
    {
        $pedido = Pedido::findOrFail($id);

        $validated = $request->validate([
            'correlation_id' => ['nullable', 'string', 'max:100'],
        ]);

        $resultado = $this->servicio->procesarSincrona($pedido, $validated['correlation_id'] ?? null);

        if (($resultado['estado'] ?? '') === 'fallido') {
            return $this->errorResponse('Error al procesar la notificación.', ['procesamiento' => [$resultado['error'] ?? 'error desconocido']], 500, $resultado);
        }

        return $this->successResponse($resultado, 'Notificación procesada sincrónicamente', 200);
    }

    public function estado(Request $request, string $correlationId): JsonResponse
    {
        $registro = $this->servicio->obtenerEstado($correlationId);

        if (! $registro) {
            return $this->errorResponse('No se encontró procesamiento para el correlation_id indicado.', null, 404);
        }

        $pedido = $registro->pedido_id ? Pedido::find($registro->pedido_id) : null;

        $user = $request->user();
        if ($pedido && $user && ! $user->esAdministrador() && $user->cliente_id !== $pedido->cliente_id) {
            return $this->errorResponse('No tiene permisos para consultar este procesamiento.', null, 403);
        }

        return $this->successResponse([
            'message_id' => $registro->message_id,
            'correlation_id' => $registro->correlation_id,
            'pedido_id' => $registro->pedido_id,
            'tipo_evento' => $registro->tipo_evento,
            'estado_procesamiento' => $registro->estado_procesamiento,
            'intentos' => $registro->intentos,
            'fecha_publicacion' => optional($registro->fecha_publicacion)->toIso8601String(),
            'fecha_inicio' => optional($registro->fecha_inicio)->toIso8601String(),
            'fecha_finalizacion' => optional($registro->fecha_finalizacion)->toIso8601String(),
            'error' => $registro->error,
        ], 'Estado de procesamiento consultado correctamente');
    }
}
