<?php

namespace App\Services\Mensajeria;

use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Wire\AMQPTable;

/**
 * Declara de forma idempotente la topologia de la practica 3.2.
 *
 * Exchange directo + una cola por destino + DLX/DLQ compartida para
 * mensajes que agotan reintentos. No toca las colas de la practica 3.1.
 */
class RabbitMQTopology
{
    public function declarar(AMQPChannel $channel): void
    {
        $config = config('rabbitmq.enrutamiento');

        $channel->exchange_declare($config['exchange'], $config['exchange_type'], false, true, false);
        $channel->exchange_declare($config['dlx_exchange'], 'direct', false, true, false);

        $channel->queue_declare($config['dlq'], false, true, false, false);
        $channel->queue_bind($config['dlq'], $config['dlx_exchange'], 'fallido');

        foreach ($config['destinos'] as $destino) {
            $argumentos = new AMQPTable([
                'x-dead-letter-exchange' => $config['dlx_exchange'],
                'x-dead-letter-routing-key' => 'fallido',
            ]);

            $channel->queue_declare(
                $destino['queue'],
                false, // passive
                true,  // durable
                false, // exclusive
                false, // auto_delete
                false,
                $argumentos
            );

            $channel->queue_bind($destino['queue'], $config['exchange'], $destino['routing_key']);
        }
    }
}
