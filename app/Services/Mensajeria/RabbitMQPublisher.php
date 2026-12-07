<?php

namespace App\Services\Mensajeria;

use App\Contracts\PublicadorMensajes;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use PhpAmqpLib\Message\AMQPMessage;
use PhpAmqpLib\Wire\AMQPTable;

class RabbitMQPublisher implements PublicadorMensajes
{
    public function publicar(array $mensaje): void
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

            // Dead letter exchange/queue
            $channel->exchange_declare($config['dlx_exchange'], 'direct', false, true, false);
            $channel->queue_declare($config['dlx_queue'], false, true, false, false);
            $channel->queue_bind($config['dlx_queue'], $config['dlx_exchange'], $config['routing_key']);

            // Main exchange/queue with DLX arguments
            $channel->exchange_declare($config['exchange'], 'topic', false, true, false);

            $arguments = new AMQPTable([
                'x-dead-letter-exchange' => $config['dlx_exchange'],
                'x-dead-letter-routing-key' => $config['routing_key'],
            ]);

            $channel->queue_declare(
                $config['queue'],
                false, // passive
                true,  // durable
                false, // exclusive
                false, // auto_delete
                false,
                $arguments
            );

            $channel->queue_bind($config['queue'], $config['exchange'], $config['routing_key']);

            $amqpMessage = new AMQPMessage(
                json_encode($mensaje, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                [
                    'content_type' => 'application/json',
                    'delivery_mode' => AMQPMessage::DELIVERY_MODE_PERSISTENT,
                    'message_id' => $mensaje['message_id'] ?? null,
                    'correlation_id' => $mensaje['correlation_id'] ?? null,
                    'timestamp' => time(),
                ]
            );

            $channel->basic_publish($amqpMessage, $config['exchange'], $config['routing_key']);
        } finally {
            if ($channel !== null) {
                try {
                    $channel->close();
                } catch (\Throwable $e) {
                    // ignore
                }
            }
            if ($connection !== null) {
                try {
                    $connection->close();
                } catch (\Throwable $e) {
                    // ignore
                }
            }
        }
    }
}
