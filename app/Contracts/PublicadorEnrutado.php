<?php

namespace App\Contracts;

interface PublicadorEnrutado
{
    /**
     * Publica un mensaje ya validado en un exchange/routing key concretos.
     *
     * La decision de destino la toma el Content-Based Router; esta interfaz
     * solo representa el transporte hacia RabbitMQ.
     *
     * @param  array<string, mixed>  $mensaje
     */
    public function publicarEn(array $mensaje, string $exchange, string $routingKey): void;
}
