<?php

namespace App\Console\Commands;

use App\Models\MensajeEnrutamiento;
use App\Services\Mensajeria\RabbitMQTopology;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Exception\AMQPTimeoutException;
use PhpAmqpLib\Message\AMQPMessage;
use Throwable;

/**
 * Base comun para los consumidores de la practica 3.2.
 *
 * Cada comando concreto define su cola, su consumidor de dominio y el tipo
 * de mensaje que espera. La topologia se declara de forma idempotente.
 */
abstract class ConsumirColaEnrutamiento extends Command
{
    abstract protected function cola(): string;

    abstract protected function nombreConsumidor(): string;

    abstract protected function tipoEsperado(): ?string;

    /**
     * @param  array<string, mixed>  $mensaje
     */
    abstract protected function procesarMensaje(array $mensaje): void;

    public function handle(RabbitMQTopology $topologia): int
    {
        $config = config('rabbitmq');
        $routingConfig = config('rabbitmq.enrutamiento');
        $connection = null;
        $channel = null;

        try {
            $connection = new AMQPStreamConnection(
                $config['host'],
                $config['port'],
                $config['user'],
                $config['password'],
                $config['vhost']
            );

            $channel = $connection->channel();
            $topologia->declarar($channel);
            $channel->basic_qos(0, 1, false);

            $once = (bool) $this->option('once');
            $procesado = false;

            $callback = function (AMQPMessage $msg) use ($channel, $routingConfig, &$procesado): void {
                $tag = $msg->delivery_info['delivery_tag'];
                $body = $msg->getBody();

                try {
                    $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException $e) {
                    Log::error('consumidor.json_invalido', [
                        'consumidor' => $this->nombreConsumidor(),
                        'cola' => $this->cola(),
                        'resultado' => 'rechazado',
                        'error' => $e->getMessage(),
                    ]);
                    $channel->basic_reject($tag, false);
                    $procesado = true;

                    return;
                }

                if (
                    ! is_array($data)
                    || empty($data['id'])
                    || empty($data['tipo'])
                    || empty($data['correlation_id'])
                    || ! isset($data['datos'])
                ) {
                    Log::error('consumidor.estructura_invalida', [
                        'consumidor' => $this->nombreConsumidor(),
                        'cola' => $this->cola(),
                        'resultado' => 'rechazado',
                    ]);
                    $channel->basic_reject($tag, false);
                    $procesado = true;

                    return;
                }

                $tipoEsperado = $this->tipoEsperado();
                if ($tipoEsperado !== null && $data['tipo'] !== $tipoEsperado) {
                    Log::warning('consumidor.tipo_inesperado', [
                        'consumidor' => $this->nombreConsumidor(),
                        'cola' => $this->cola(),
                        'message_id' => $data['id'],
                        'correlation_id' => $data['correlation_id'],
                        'tipo' => $data['tipo'],
                        'tipo_esperado' => $tipoEsperado,
                        'resultado' => 'rechazado',
                    ]);
                    $channel->basic_reject($tag, false);
                    $procesado = true;

                    return;
                }

                Log::info('consumidor.mensaje_recibido', [
                    'consumidor' => $this->nombreConsumidor(),
                    'cola' => $this->cola(),
                    'message_id' => $data['id'],
                    'correlation_id' => $data['correlation_id'],
                    'tipo' => $data['tipo'],
                    'resultado' => 'recibido',
                ]);

                try {
                    $this->procesarMensaje($data);
                    $channel->basic_ack($tag);

                    Log::info('consumidor.ack_enviado', [
                        'consumidor' => $this->nombreConsumidor(),
                        'cola' => $this->cola(),
                        'message_id' => $data['id'],
                        'correlation_id' => $data['correlation_id'],
                        'tipo' => $data['tipo'],
                        'resultado' => 'ack',
                    ]);
                } catch (Throwable $e) {
                    $registro = MensajeEnrutamiento::where('message_id', $data['id'])->first();
                    $intentos = 0;

                    if ($registro) {
                        $registro->increment('intentos');
                        $registro->refresh();
                        $intentos = $registro->intentos;
                    }

                    $maxReintentos = (int) ($routingConfig['max_retries'] ?? 3);

                    Log::error('consumidor.error_procesamiento', [
                        'consumidor' => $this->nombreConsumidor(),
                        'cola' => $this->cola(),
                        'message_id' => $data['id'],
                        'correlation_id' => $data['correlation_id'],
                        'tipo' => $data['tipo'],
                        'intentos' => $intentos,
                        'max_reintentos' => $maxReintentos,
                        'resultado' => 'error',
                        'error' => $e->getMessage(),
                    ]);

                    if ($registro && $intentos >= $maxReintentos) {
                        $registro->estado = MensajeEnrutamiento::ESTADO_FALLIDO;
                        $registro->error = $e->getMessage();
                        $registro->fecha_procesamiento = now();
                        $registro->save();

                        // Sin requeue: la cola lo deriva a la DLQ configurada.
                        $channel->basic_reject($tag, false);
                    } elseif ($registro) {
                        $channel->basic_reject($tag, true);
                    } else {
                        // Sin registro no hay forma de limitar reintentos: no se reencola.
                        $channel->basic_reject($tag, false);
                    }
                }

                $procesado = true;
            };

            $consumerTag = $config['consumer_tag'] . '-' . strtolower($this->nombreConsumidor());
            $channel->basic_consume($this->cola(), $consumerTag, false, false, false, false, $callback);

            $this->info("Consumidor {$this->nombreConsumidor()} iniciado. Cola: {$this->cola()}");

            if ($once) {
                while (! $procesado && count($channel->callbacks)) {
                    try {
                        $channel->wait(null, false, 5);
                    } catch (AMQPTimeoutException $e) {
                        break;
                    }
                }
            } else {
                while (count($channel->callbacks)) {
                    $channel->wait();
                }
            }
        } catch (Throwable $e) {
            $this->error('Error en consumidor: ' . $e->getMessage());
            Log::error('consumidor.error_fatal', [
                'consumidor' => $this->nombreConsumidor(),
                'cola' => $this->cola(),
                'resultado' => 'error',
                'error' => $e->getMessage(),
            ]);

            return self::FAILURE;
        } finally {
            if ($channel !== null) {
                try {
                    $channel->close();
                } catch (Throwable $e) {
                }
            }

            if ($connection !== null) {
                try {
                    $connection->close();
                } catch (Throwable $e) {
                }
            }
        }

        return self::SUCCESS;
    }
}
