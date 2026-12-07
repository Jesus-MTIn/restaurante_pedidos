<?php

namespace App\Services\Mensajeria;

/**
 * Message Filter: decide si un mensaje estructuralmente valido cumple las
 * reglas de negocio para continuar hacia el Content-Based Router.
 *
 * Se ejecuta despues de la validacion estructural y antes del enrutamiento.
 * Un tipo desconocido se deja pasar deliberadamente para que el enrutador
 * lo derive a pedidos.no_enrutables y quede registrado para revision.
 */
class MessageFilter
{
    /**
     * Estado esperado en datos.estado para cada tipo de evento conocido.
     *
     * @var array<string, string>
     */
    private const ESTADOS_ESPERADOS = [
        'pedido.creado' => 'pendiente',
        'pedido.confirmado' => 'confirmado',
        'pedido.cancelado' => 'cancelado',
    ];

    /**
     * @param  array<string, mixed>  $mensaje
     * @return array{aceptado: bool, motivo: ?string, regla: string, estado_esperado: ?string}
     */
    public function evaluar(array $mensaje): array
    {
        $tipo = (string) ($mensaje['tipo'] ?? '');
        $estado = $mensaje['datos']['estado'] ?? null;

        if (! array_key_exists($tipo, self::ESTADOS_ESPERADOS)) {
            return [
                'aceptado' => true,
                'motivo' => null,
                'regla' => 'tipo_no_reconocido_se_permite_para_revision',
                'estado_esperado' => null,
            ];
        }

        $esperado = self::ESTADOS_ESPERADOS[$tipo];

        if ($estado !== $esperado) {
            return [
                'aceptado' => false,
                'motivo' => "El estado '{$estado}' no corresponde al tipo '{$tipo}'; se esperaba '{$esperado}'.",
                'regla' => 'coherencia_tipo_estado',
                'estado_esperado' => $esperado,
            ];
        }

        return [
            'aceptado' => true,
            'motivo' => null,
            'regla' => 'coherencia_tipo_estado',
            'estado_esperado' => $esperado,
        ];
    }
}
