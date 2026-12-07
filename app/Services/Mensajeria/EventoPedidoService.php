<?php

namespace App\Services\Mensajeria;

use App\Models\Pedido;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Traduce transiciones reales del modelo Pedido a mensajes del contrato 3.2.
 *
 * Un fallo de transporte no revierte la operacion de negocio ya confirmada:
 * se registra el error y se devuelve null. El endpoint de diagnostico si
 * propaga el error de transporte con HTTP 503.
 */
class EventoPedidoService
{
    public function __construct(private readonly EnrutadorMensajes $enrutador)
    {
    }

    /**
     * @return array<string, mixed>|null
     */
    public function publicarCreado(Pedido $pedido, ?string $correlationId = null): ?array
    {
        return $this->publicar($pedido, 'pedido.creado', 'pendiente', 'media', $correlationId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function publicarConfirmado(Pedido $pedido, ?string $correlationId = null): ?array
    {
        return $this->publicar($pedido, 'pedido.confirmado', 'confirmado', 'alta', $correlationId);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function publicarCancelado(Pedido $pedido, ?string $correlationId = null): ?array
    {
        return $this->publicar($pedido, 'pedido.cancelado', 'cancelado', 'alta', $correlationId);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function publicar(
        Pedido $pedido,
        string $tipo,
        string $estado,
        string $prioridad,
        ?string $correlationId
    ): ?array {
        $correlationId = trim((string) $correlationId);
        if ($correlationId === '') {
            $correlationId = 'practica-3.2-' . $tipo . '-' . $pedido->id . '-' . Str::uuid();
        }

        $mensaje = [
            'id' => (string) Str::uuid(),
            'tipo' => $tipo,
            'prioridad' => $prioridad,
            'correlation_id' => $correlationId,
            'datos' => [
                'pedido_id' => $pedido->id,
                'estado' => $estado,
                'codigo' => $pedido->codigo,
            ],
        ];

        try {
            return $this->enrutador->enrutar($mensaje);
        } catch (ValidationException $e) {
            Log::error('pedido.evento_validacion_fallida', [
                'etapa' => 'validacion',
                'message_id' => $mensaje['id'],
                'correlation_id' => $correlationId,
                'tipo' => $tipo,
                'pedido_id' => $pedido->id,
                'errores' => array_keys($e->errors()),
            ]);

            return null;
        } catch (Throwable $e) {
            Log::error('pedido.evento_transporte_fallido', [
                'etapa' => 'publicacion',
                'message_id' => $mensaje['id'],
                'correlation_id' => $correlationId,
                'tipo' => $tipo,
                'pedido_id' => $pedido->id,
                'resultado' => 'error_transporte',
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }
}
