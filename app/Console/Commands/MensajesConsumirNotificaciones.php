<?php

namespace App\Console\Commands;

use App\Models\ProcesamientoMensaje;
use App\Services\Mensajeria\ProcesadorNotificacionPedido;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;

class MensajesConsumirNotificaciones extends Command
{
    protected $signature = 'mensajes:consumir-notificaciones {--once : Procesa un solo mensaje y termina}';

    protected $description = 'Consume notificaciones de pedidos desde RabbitMQ';

    public function handle(ProcesadorNotificacionPedido $procesador): int
    {
        $config = config('rabbitmq');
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

            // Topología (idempotente)
            $channel->exchange_declare($config['dlx_exchange'], 'direct', false, true, false);
            $channel->queue_declare($config['dlx_queue'], false, true, false, false);
            $channel->queue_bind($config['dlx_queue'], $config['dlx_exchange'], $config['routing_key']);

            $channel->exchange_declare($config['exchange'], 'topic', false, true, false);

            $arguments = new AMQPTable([
                'x-dead-letter-exchange' => $config['dlx_exchange'],
                'x-dead-letter-routing-key' => $config['routing_key'],
            ]);

            $channel->queue_declare(
                $config['queue'],
                false,
                true,
                false,
                false,
                false,
                $arguments
            );
            $channel->queue_bind($config['queue'], $config['exchange'], $config['routing_key']);

            $channel->basic_qos(0, 1, false);

            $once = (bool) $this->option('once');
            $procesado = false;

            $callback = function (AMQPMessage $msg) use ($config, $procesador, &$procesado, $once, $channel): void {
                $tag = $msg->delivery_info['delivery_tag'];
                $body = $msg->getBody();

                try {
                    $data = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
                } catch (\JsonException $e) {
                    Log::error('Mensaje inválido (JSON): ' . $e->getMessage(), ['body' => $body]);
                    $channel->basic_reject($tag, false);
                    $procesado = true;
                    return;
                }

                if (! is_array($data) || empty($data['message_id']) || empty($data['correlation_id']) || empty($data['tipo']) || empty($data['payload'])) {
                    Log::error('Mensaje con estructura inválida', ['body' => $body]);
                    $channel->basic_reject($tag, false);
                    $procesado = true;
                    return;
                }

                $messageId = $data['message_id'];
                $correlationId = $data['correlation_id'];

                Log::info('Inicio procesamiento de notificación', [
                    'message_id' => $messageId,
                    'correlation_id' => $correlationId,
                ]);

                try {
                    $procesador->procesar($data);

                    $channel->basic_ack($tag);

                    Log::info('Mensaje procesado y ACK enviado', [
                        'message_id' => $messageId,
                        'correlation_id' => $correlationId,
                    ]);
                } catch (\Throwable $e) {
                    Log::error('Error procesando mensaje: ' . $e->getMessage(), [
                        'message_id' => $messageId,
                        'correlation_id' => $correlationId,
                    ]);

                    $registro = ProcesamientoMensaje::where('message_id', $messageId)->first();
                    if ($registro) {
                        $registro->increment('intentos');
                        $registro->refresh();

                        if ($registro->intentos >= $config['max_retries']) {
                            $registro->estado_procesamiento = ProcesamientoMensaje::ESTADO_FALLIDO;
                            $registro->fecha_finalizacion = now();
                            $registro->error = $e->getMessage();
                            $registro->save();

                            $channel->basic_reject($tag, false);
                        } else {
                            $channel->basic_reject($tag, true);
                        }
                    } else {
                        $channel->basic_reject($tag, false);
                    }
                }

                $procesado = true;
            };

            $consumerTag = $config['consumer_tag'];
            $channel->basic_consume($config['queue'], $consumerTag, false, false, false, false, $callback);

            $this->info('Consumidor iniciado. Cola: ' . $config['queue']);

            if ($once) {
                while (! $procesado && count($channel->callbacks)) {
                    try {
                        $channel->wait(null, false, 5);
                    } catch (\PhpAmqpLib\Exception\AMQPTimeoutException $e) {
                        break;
                    }
                }
            } else {
                while (count($channel->callbacks)) {
                    $channel->wait();
                }
            }
        } catch (\Throwable $e) {
            $this->error('Error en consumidor: ' . $e->getMessage());
            Log::error('Error en consumidor: ' . $e->getMessage());

            return self::FAILURE;
        } finally {
            if ($channel !== null) {
                try {
                    $channel->close();
                } catch (\Throwable $e) {
                }
            }
            if ($connection !== null) {
                try {
                    $connection->close();
                } catch (\Throwable $e) {
                }
            }
        }

        return self::SUCCESS;
    }
}
