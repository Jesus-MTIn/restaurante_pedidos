<?php

return [
    'host' => env('RABBITMQ_HOST', '127.0.0.1'),
    'port' => (int) env('RABBITMQ_PORT', 5672),
    'user' => env('RABBITMQ_USER', 'guest'),
    'password' => env('RABBITMQ_PASSWORD', 'guest'),
    'vhost' => env('RABBITMQ_VHOST', '/'),
    'exchange' => env('RABBITMQ_EXCHANGE', 'pedidos.eventos'),
    'queue' => env('RABBITMQ_QUEUE', 'pedidos.notificaciones'),
    'routing_key' => env('RABBITMQ_ROUTING_KEY', 'pedido.notificacion_solicitada'),
    'dlx_exchange' => env('RABBITMQ_DLX_EXCHANGE', 'pedidos.dlx'),
    'dlx_queue' => env('RABBITMQ_DLX_QUEUE', 'pedidos.notificaciones.dlq'),
    'consumer_tag' => env('RABBITMQ_CONSUMER_TAG', 'estacionburger-notificaciones'),
    'max_retries' => (int) env('RABBITMQ_MAX_RETRIES', 3),
    'processing_delay_ms' => (int) env('NOTIFICACION_DELAY_MS', 0),

    /*
    |--------------------------------------------------------------------------
    | Practica 3.2 - Enrutamiento y filtrado
    |--------------------------------------------------------------------------
    |
    | Topologia independiente de la practica 3.1. Se usa un exchange direct
    | y una cola por destino de negocio. El Content-Based Router decide la
    | routing key y el publicador solo se encarga del transporte.
    |
    */
    'enrutamiento' => [
        'exchange' => env('RABBITMQ_ROUTING_EXCHANGE', 'pedidos.routing'),
        'exchange_type' => 'direct',
        'dlx_exchange' => env('RABBITMQ_ROUTING_DLX_EXCHANGE', 'pedidos.routing.dlx'),
        'dlq' => env('RABBITMQ_ROUTING_DLQ', 'pedidos.routing.dlq'),
        'max_retries' => (int) env('RABBITMQ_ROUTING_MAX_RETRIES', 3),
        'destinos' => [
            'pedidos.creados' => [
                'queue' => 'pedidos.creados',
                'routing_key' => 'pedido.creado',
            ],
            'pedidos.confirmados' => [
                'queue' => 'pedidos.confirmados',
                'routing_key' => 'pedido.confirmado',
            ],
            'pedidos.cancelados' => [
                'queue' => 'pedidos.cancelados',
                'routing_key' => 'pedido.cancelado',
            ],
            'pedidos.no_enrutables' => [
                'queue' => 'pedidos.no_enrutables',
                'routing_key' => 'pedido.no_enrutable',
            ],
        ],
    ],
];
