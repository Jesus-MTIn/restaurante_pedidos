<?php

namespace App\Services\Mensajeria;

/**
 * Content-Based Router: inspecciona el contenido del mensaje y selecciona
 * un unico destino de negocio (cola + routing key).
 *
 * La seleccion del destino esta separada de la publicacion en RabbitMQ.
 */
class ContentBasedRouter
{
    public const DESTINO_CREADOS = 'pedidos.creados';
    public const DESTINO_CONFIRMADOS = 'pedidos.confirmados';
    public const DESTINO_CANCELADOS = 'pedidos.cancelados';
    public const DESTINO_NO_ENRUTABLES = 'pedidos.no_enrutables';

    /**
     * Reglas explicitas de distribucion por tipo de evento.
     *
     * @var array<string, string>
     */
    private const REGLAS = [
        'pedido.creado' => self::DESTINO_CREADOS,
        'pedido.confirmado' => self::DESTINO_CONFIRMADOS,
        'pedido.cancelado' => self::DESTINO_CANCELADOS,
    ];

    /**
     * @return array{tipo: string, destino: string, routing_key: string, conocido: bool}
     */
    public function resolver(string $tipo): array
    {
        $conocido = array_key_exists($tipo, self::REGLAS);
        $destino = self::REGLAS[$tipo] ?? self::DESTINO_NO_ENRUTABLES;

        $destinos = config('rabbitmq.enrutamiento.destinos', []);
        $definicion = $destinos[$destino] ?? null;

        if (! is_array($definicion) || empty($definicion['routing_key'])) {
            throw new \RuntimeException("No existe configuracion de enrutamiento para el destino '{$destino}'.");
        }

        return [
            'tipo' => $tipo,
            'destino' => $destino,
            'routing_key' => (string) $definicion['routing_key'],
            'conocido' => $conocido,
        ];
    }

    public function exchange(): string
    {
        return (string) config('rabbitmq.enrutamiento.exchange', 'pedidos.routing');
    }
}
