<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\TransporteMensajeException;
use App\Http\Controllers\Controller;
use App\Models\MensajeEnrutamiento;
use App\Services\Mensajeria\EnrutadorMensajes;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MensajeEnrutamientoController extends Controller
{
    use ApiResponse;

    /**
     * Endpoint de diagnostico de la practica 3.2.
     *
     * Usa exactamente el mismo flujo que el proceso real:
     * validacion -> Message Filter -> Content-Based Router -> publicacion.
     */
    public function store(Request $request, EnrutadorMensajes $enrutador): JsonResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        try {
            $resultado = $enrutador->enrutar($request->all());
        } catch (ValidationException $e) {
            return $this->errorResponse(
                'El mensaje no cumple el contrato JSON.',
                $e->errors(),
                422
            );
        } catch (TransporteMensajeException $e) {
            return $this->errorResponse(
                'No se pudo publicar el mensaje en RabbitMQ.',
                ['transporte' => [$e->getMessage()]],
                503,
                [
                    'message_id' => $e->messageId(),
                    'correlation_id' => $e->correlationId(),
                    'estado' => 'error_transporte',
                ]
            );
        }

        $data = [
            'message_id' => $resultado['message_id'],
            'correlation_id' => $resultado['correlation_id'],
            'tipo' => $resultado['tipo'],
            'estado' => $resultado['estado'],
            'publicado' => $resultado['publicado'],
            'destino' => $resultado['destino'],
            'routing_key' => $resultado['routing_key'],
            'motivo' => $resultado['motivo'] ?? null,
        ];

        if (isset($resultado['filtro'])) {
            $data['filtro'] = $resultado['filtro'];
        }

        return match ($resultado['estado']) {
            'filtrado' => $this->errorResponse(
                'Mensaje rechazado por el Message Filter; no fue publicado en colas de negocio.',
                null,
                409,
                $data
            ),
            'duplicado' => $this->successResponse(
                $data,
                'El mensaje ya habia sido publicado; no se volvio a publicar.',
                200
            ),
            'no_enrutable' => $this->successResponse(
                $data,
                'Mensaje estructuralmente valido enviado a revision (no enrutable).',
                202
            ),
            default => $this->successResponse(
                $data,
                'Mensaje aceptado y publicado para procesamiento asincrono.',
                202
            ),
        };
    }

    public function show(string $messageId): JsonResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        $registro = MensajeEnrutamiento::where('message_id', $messageId)->first();

        if (! $registro) {
            return $this->errorResponse('No se encontro el mensaje de enrutamiento indicado.', null, 404);
        }

        return $this->successResponse($this->serializar($registro), 'Estado de enrutamiento consultado correctamente');
    }

    public function porCorrelacion(string $correlationId): JsonResponse
    {
        abort_unless(app()->environment(['local', 'testing']), 404);

        $registros = MensajeEnrutamiento::where('correlation_id', $correlationId)
            ->orderBy('id')
            ->get();

        if ($registros->isEmpty()) {
            return $this->errorResponse('No se encontraron mensajes para el correlation_id indicado.', null, 404);
        }

        return $this->successResponse(
            $registros->map(fn (MensajeEnrutamiento $registro) => $this->serializar($registro))->all(),
            'Trazabilidad consultada correctamente'
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function serializar(MensajeEnrutamiento $registro): array
    {
        return [
            'message_id' => $registro->message_id,
            'correlation_id' => $registro->correlation_id,
            'tipo' => $registro->tipo,
            'prioridad' => $registro->prioridad,
            'pedido_id' => $registro->pedido_id,
            'estado' => $registro->estado,
            'destino' => $registro->destino,
            'routing_key' => $registro->routing_key,
            'filtro_resultado' => $registro->filtro_resultado,
            'filtro_motivo' => $registro->filtro_motivo,
            'consumidor' => $registro->consumidor,
            'resultado_procesamiento' => $registro->resultado_procesamiento,
            'intentos' => $registro->intentos,
            'publicado' => $registro->fecha_publicacion !== null,
            'fecha_publicacion' => optional($registro->fecha_publicacion)->toIso8601String(),
            'fecha_procesamiento' => optional($registro->fecha_procesamiento)->toIso8601String(),
            'error' => $registro->error,
        ];
    }
}
