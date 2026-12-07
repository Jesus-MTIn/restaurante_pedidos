<?php

namespace Tests\Feature;

use App\Contracts\PublicadorEnrutado;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PedidosPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EventosPedidoIntegracionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->seed(PedidosPruebaSeeder::class);
        $this->withBasicAuth('cliente1@estacionburger.test', 'password');
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadPedido(): array
    {        return [
            'cliente_id' => 1,
            'productos' => [
                ['producto_id' => 1, 'cantidad' => 2],
                ['producto_id' => 3, 'cantidad' => 1],
            ],
            'entrega' => [
                'direccion' => 'Calle Practica 32',
                'referencia' => 'Casa blanca',
                'observaciones' => 'Entregar en recepcion',
                'latitud' => -0.94886,
                'longitud' => -80.63806,
            ],
        ];
    }

    private function publicadorEspia(): object
    {
        $publicador = new class implements PublicadorEnrutado {
            /** @var array<int, array<string, mixed>> */
            public array $mensajes = [];

            public function publicarEn(array $mensaje, string $exchange, string $routingKey): void
            {
                $this->mensajes[] = [
                    'mensaje' => $mensaje,
                    'exchange' => $exchange,
                    'routing_key' => $routingKey,
                ];
            }
        };

        $this->app->instance(PublicadorEnrutado::class, $publicador);

        return $publicador;
    }

    public function test_creacion_y_cambios_de_estado_generan_eventos_enrutados(): void
    {
        // Se usa el administrador durante toda la prueba para evitar que el
        // guard conserve al cliente entre peticiones de la misma sesion.
        $this->app['auth']->forgetGuards();
        $this->withBasicAuth('admin@estacionburger.test', 'password');

        $publicador = $this->publicadorEspia();

        $creacion = $this->postJson('/api/v1/pedidos', $this->payloadPedido(), [
            'X-Correlation-Id' => 'practica-32-proceso-creado',
        ]);

        $creacion->assertStatus(201);
        $pedidoId = $creacion->json('data.id');

        $this->assertCount(1, $publicador->mensajes);
        $this->assertSame('pedido.creado', $publicador->mensajes[0]['mensaje']['tipo']);
        $this->assertSame('pedido.creado', $publicador->mensajes[0]['routing_key']);
        $this->assertSame('pedidos.routing', $publicador->mensajes[0]['exchange']);
        $this->assertSame('practica-32-proceso-creado', $publicador->mensajes[0]['mensaje']['correlation_id']);
        $this->assertSame('pendiente', $publicador->mensajes[0]['mensaje']['datos']['estado']);

        $this->assertDatabaseHas('mensajes_enrutamiento', [
            'correlation_id' => 'practica-32-proceso-creado',
            'tipo' => 'pedido.creado',
            'estado' => 'publicado',
            'destino' => 'pedidos.creados',
        ]);

        $confirmacion = $this->patchJson("/api/v1/pedidos/{$pedidoId}/estado", ['estado' => 'confirmado'], [
            'X-Correlation-Id' => 'practica-32-proceso-confirmado',
        ]);

        $confirmacion->assertStatus(200);

        $this->assertCount(2, $publicador->mensajes);
        $this->assertSame('pedido.confirmado', $publicador->mensajes[1]['mensaje']['tipo']);
        $this->assertSame('pedido.confirmado', $publicador->mensajes[1]['routing_key']);
        $this->assertSame('confirmado', $publicador->mensajes[1]['mensaje']['datos']['estado']);

        $this->patchJson("/api/v1/pedidos/{$pedidoId}/estado", ['estado' => 'cancelado'], [
            'X-Correlation-Id' => 'practica-32-proceso-cancelado',
        ])->assertStatus(200);

        $this->assertCount(3, $publicador->mensajes);
        $this->assertSame('pedido.cancelado', $publicador->mensajes[2]['mensaje']['tipo']);
        $this->assertSame('pedido.cancelado', $publicador->mensajes[2]['routing_key']);
        $this->assertSame('cancelado', $publicador->mensajes[2]['mensaje']['datos']['estado']);

        $this->assertDatabaseHas('mensajes_enrutamiento', [
            'correlation_id' => 'practica-32-proceso-confirmado',
            'destino' => 'pedidos.confirmados',
        ]);
        $this->assertDatabaseHas('mensajes_enrutamiento', [
            'correlation_id' => 'practica-32-proceso-cancelado',
            'destino' => 'pedidos.cancelados',
        ]);
    }

    public function test_fallo_de_transporte_no_revierte_la_creacion_del_pedido(): void
    {
        $publicador = new class implements PublicadorEnrutado {
            public function publicarEn(array $mensaje, string $exchange, string $routingKey): void
            {
                throw new \RuntimeException('broker caido');
            }
        };

        $this->app->instance(PublicadorEnrutado::class, $publicador);

        $response = $this->postJson('/api/v1/pedidos', $this->payloadPedido(), [
            'X-Correlation-Id' => 'practica-32-proceso-fallo',
        ]);

        $response->assertStatus(201)->assertJsonPath('success', true);

        $this->assertDatabaseHas('pedidos', ['id' => $response->json('data.id')]);
        $this->assertDatabaseHas('mensajes_enrutamiento', [
            'correlation_id' => 'practica-32-proceso-fallo',
            'estado' => 'fallido',
        ]);
    }
}
