<?php

namespace App\Services\Mensajeria;

use App\Contracts\PublicadorEnrutado;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;

class RabbitMQRoutingPublisher implements PublicadorEnrutado
{
    public function __construct(private readonly RabbitMQTopology $topologia)
    {
    }

    /**
     * @param  array<string, mixed>  $mensaje
     */
    public function publicarEn(array $mensaje, string $exchange, string $routingKey): void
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
            $this->topologia->declarar($channel);

            $amqpMessage = new AMQPMessage(
                json_encode($mensaje, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                [
                    'content_type' => 'application/json',
                    'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                    'message_id' => $mensaje['id'] ?? null,
                    'correlation_id' => $mensaje['correlation_id'] ?? null,
                    'type' => $mensaje['tipo'] ?? null,
                    'app_id' => 'estacionburger-practica-3.2',
                    'timestamp' => time(),
                ]
            );

            $channel->basic_publish($amqpMessage, $exchange, $routingKey);
        } finally {
            if ($channel !== null) {
                try {
                    $channel->close();
                } catch (\Throwable $e) {
                    // La conexion ya no es utilizable; se ignora el cierre.
                }
            }

            if ($connection !== null) {
                try {
                    $connection->close();
                } catch (\Throwable $e) {
                    // La conexion ya no es utilizable; se ignora el cierre.
                }
            }
        }
    }
}
