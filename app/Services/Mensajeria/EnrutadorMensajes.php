<?php

namespace App\Services\Mensajeria;

use App\Contracts\PublicadorEnrutado;
use App\Exceptions\TransporteMensajeException;
use App\Models\MensajeEnrutamiento;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Orquesta el flujo de la practica 3.2:
 *
 *   validacion estructural -> Message Filter -> Content-Based Router -> publicacion
 *
 * Mantiene separadas las responsabilidades: el validador no conoce reglas de
 * negocio, el filtro no publica, el router no publica y el publicador no decide
 * destinos.
 */
class EnrutadorMensajes
{
    public function __construct(
        private readonly ValidadorContratoMensaje $validador,
        private readonly MessageFilter $filtro,
        private readonly ContentBasedRouter $router,
        private readonly PublicadorEnrutado $publicador
    ) {
    }

    /**
     * @param  array<string, mixed>  $mensaje
     * @return array<string, mixed>
     *
     * @throws ValidationException
     * @throws TransporteMensajeException
     */
    public function enrutar(array $mensaje): array
    {
        Log::info('mensaje.recibido', [
            'etapa' => 'recepcion',
            'message_id' => $mensaje['id'] ?? null,
            'correlation_id' => $mensaje['correlation_id'] ?? null,
            'tipo' => $mensaje['tipo'] ?? null,
        ]);

        try {
            $validado = $this->validador->validar($mensaje);
        } catch (ValidationException $e) {
            Log::warning('mensaje.validacion_rechazada', [
                'etapa' => 'validacion',
                'message_id' => $mensaje['id'] ?? null,
                'correlation_id' => $mensaje['correlation_id'] ?? null,
                'tipo' => $mensaje['tipo'] ?? null,
                'resultado' => 'rechazado',
                'errores' => array_keys($e->errors()),
            ]);

            throw $e;
        }

        $messageId = (string) $validado['id'];
        $correlationId = (string) $validado['correlation_id'];
        $tipo = (string) $validado['tipo'];

        Log::info('mensaje.validacion_aceptada', [
            'etapa' => 'validacion',
            'message_id' => $messageId,
            'correlation_id' => $correlationId,
            'tipo' => $tipo,
            'resultado' => 'aceptado',
        ]);

        $registro = MensajeEnrutamiento::firstOrNew(['message_id' => $messageId]);

        if ($registro->exists && $registro->fecha_publicacion !== null) {
            Log::info('mensaje.duplicado', [
                'etapa' => 'idempotencia',
                'message_id' => $messageId,
                'correlation_id' => $correlationId,
                'tipo' => $tipo,
                'resultado' => 'duplicado',
            ]);

            return [
                'message_id' => $messageId,
                'correlation_id' => $correlationId,
                'tipo' => $tipo,
                'estado' => 'duplicado',
                'publicado' => false,
                'destino' => $registro->destino,
                'routing_key' => $registro->routing_key,
                'motivo' => 'El mensaje ya fue publicado previamente; no se volvio a publicar.',
            ];
        }

        $registro->fill([
            'correlation_id' => $correlationId,
            'tipo' => $tipo,
            'prioridad' => (string) $validado['prioridad'],
            'pedido_id' => $validado['datos']['pedido_id'] ?? null,
            'datos' => $validado['datos'],
            'estado' => MensajeEnrutamiento::ESTADO_VALIDADO,
            'error' => null,
        ])->save();

        $decision = $this->filtro->evaluar($validado);

        if (! $decision['aceptado']) {
            $registro->estado = MensajeEnrutamiento::ESTADO_FILTRADO;
            $registro->filtro_resultado = 'rechazado';
            $registro->filtro_motivo = $decision['motivo'];
            $registro->destino = null;
            $registro->routing_key = null;
            $registro->save();

            Log::warning('mensaje.filtro_rechazado', [
                'etapa' => 'filtro',
                'message_id' => $messageId,
                'correlation_id' => $correlationId,
                'tipo' => $tipo,
                'resultado' => 'rechazado',
                'regla' => $decision['regla'],
                'motivo' => $decision['motivo'],
            ]);

            return [
                'message_id' => $messageId,
                'correlation_id' => $correlationId,
                'tipo' => $tipo,
                'estado' => 'filtrado',
                'publicado' => false,
                'destino' => null,
                'routing_key' => null,
                'motivo' => $decision['motivo'],
                'filtro' => $decision,
            ];
        }

        $registro->filtro_resultado = 'aceptado';
        $registro->filtro_motivo = null;

        Log::info('mensaje.filtro_aceptado', [
            'etapa' => 'filtro',
            'message_id' => $messageId,
            'correlation_id' => $correlationId,
            'tipo' => $tipo,
            'resultado' => 'aceptado',
            'regla' => $decision['regla'],
        ]);

        $ruta = $this->router->resolver($tipo);
        $exchange = $this->router->exchange();

        $registro->destino = $ruta['destino'];
        $registro->routing_key = $ruta['routing_key'];
        $registro->estado = $ruta['conocido']
            ? MensajeEnrutamiento::ESTADO_ENRUTADO
            : MensajeEnrutamiento::ESTADO_NO_ENRUTABLE;
        $registro->save();

        Log::info('mensaje.routing', [
            'etapa' => 'routing',
            'message_id' => $messageId,
            'correlation_id' => $correlationId,
            'tipo' => $tipo,
            'destino' => $ruta['destino'],
            'routing_key' => $ruta['routing_key'],
            'resultado' => $ruta['conocido'] ? 'aceptado' : 'no_enrutable',
        ]);

        try {
            $this->publicador->publicarEn($validado, $exchange, $ruta['routing_key']);
        } catch (Throwable $e) {
            $registro->estado = MensajeEnrutamiento::ESTADO_FALLIDO;
            $registro->error = $e->getMessage();
            $registro->save();

            Log::error('mensaje.transporte_error', [
                'etapa' => 'publicacion',
                'message_id' => $messageId,
                'correlation_id' => $correlationId,
                'tipo' => $tipo,
                'destino' => $ruta['destino'],
                'routing_key' => $ruta['routing_key'],
                'resultado' => 'error_transporte',
                'error' => $e->getMessage(),
            ]);

            throw new TransporteMensajeException(
                'No se pudo publicar el mensaje en RabbitMQ: ' . $e->getMessage(),
                $messageId,
                $correlationId,
                $e
            );
        }

        $registro->fecha_publicacion = now();
        $registro->estado = $ruta['conocido']
            ? MensajeEnrutamiento::ESTADO_PUBLICADO
            : MensajeEnrutamiento::ESTADO_NO_ENRUTABLE;
        $registro->save();

        Log::info('mensaje.publicado', [
            'etapa' => 'publicacion',
            'message_id' => $messageId,
            'correlation_id' => $correlationId,
            'tipo' => $tipo,
            'destino' => $ruta['destino'],
            'routing_key' => $ruta['routing_key'],
            'resultado' => $ruta['conocido'] ? 'publicado' : 'no_enrutable',
        ]);

        return [
            'message_id' => $messageId,
            'correlation_id' => $correlationId,
            'tipo' => $tipo,
            'estado' => $ruta['conocido'] ? 'publicado' : 'no_enrutable',
            'publicado' => true,
            'destino' => $ruta['destino'],
            'routing_key' => $ruta['routing_key'],
            'motivo' => $ruta['conocido'] ? null : 'Tipo no reconocido; el mensaje fue enviado a revision.',
            'filtro' => $decision,
        ];
    }
}
