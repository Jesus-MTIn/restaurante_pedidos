<?php

namespace Tests\Feature;

use App\Contracts\PublicadorEnrutado;
use App\Models\MensajeEnrutamiento;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PedidosPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Mockery;
use Tests\TestCase;

class EnrutamientoApiTest extends TestCase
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
    private function mensaje(string $tipo, string $estado, array $overrides = []): array
    {
        return array_merge([
            'id' => (string) Str::uuid(),
            'tipo' => $tipo,
            'prioridad' => 'media',
            'correlation_id' => 'practica-32-caso',
            'datos' => [
                'pedido_id' => 1,
                'estado' => $estado,
            ],
        ], $overrides);
    }

    private function publicadorQueEspera(string $routingKey, int $veces = 1): Mockery\MockInterface
    {
        $mock = Mockery::mock(PublicadorEnrutado::class);
        $mock->shouldReceive('publicarEn')
            ->times($veces)
            ->withArgs(function (array $mensaje, string $exchange, string $key) use ($routingKey): bool {
                return $exchange === 'pedidos.routing'
                    && $key === $routingKey
                    && isset($mensaje['id'], $mensaje['correlation_id']);
            });

        $this->app->instance(PublicadorEnrutado::class, $mock);

        return $mock;
    }

    public function test_caso_1_pedido_creado_se_enruta_a_pedidos_creados(): void
    {
        $this->publicadorQueEspera('pedido.creado');

        $response = $this->postJson('/api/v1/mensajes/enrutar', $this->mensaje('pedido.creado', 'pendiente', [
            'correlation_id' => 'practica-32-caso-01',
        ]));

        $response->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.estado', 'publicado')
            ->assertJsonPath('data.destino', 'pedidos.creados')
            ->assertJsonPath('data.routing_key', 'pedido.creado')
            ->assertJsonPath('data.correlation_id', 'practica-32-caso-01');

        $this->assertDatabaseHas('mensajes_enrutamiento', [
            'correlation_id' => 'practica-32-caso-01',
            'tipo' => 'pedido.creado',
            'estado' => 'publicado',
            'destino' => 'pedidos.creados',
            'filtro_resultado' => 'aceptado',
        ]);
    }

    public function test_caso_2_pedido_confirmado_se_enruta_a_pedidos_confirmados(): void
    {
        $this->publicadorQueEspera('pedido.confirmado');

        $response = $this->postJson('/api/v1/mensajes/enrutar', $this->mensaje('pedido.confirmado', 'confirmado', [
            'prioridad' => 'alta',
            'correlation_id' => 'practica-32-caso-02',
        ]));

        $response->assertStatus(202)
            ->assertJsonPath('data.destino', 'pedidos.confirmados')
            ->assertJsonPath('data.routing_key', 'pedido.confirmado');

        $this->assertDatabaseHas('mensajes_enrutamiento', [
            'correlation_id' => 'practica-32-caso-02',
            'estado' => 'publicado',
            'destino' => 'pedidos.confirmados',
        ]);
    }

    public function test_caso_3_pedido_cancelado_se_enruta_a_pedidos_cancelados(): void
    {
        $this->publicadorQueEspera('pedido.cancelado');

        $response = $this->postJson('/api/v1/mensajes/enrutar', $this->mensaje('pedido.cancelado', 'cancelado', [
            'prioridad' => 'alta',
            'correlation_id' => 'practica-32-caso-03',
        ]));

        $response->assertStatus(202)
            ->assertJsonPath('data.destino', 'pedidos.cancelados')
            ->assertJsonPath('data.routing_key', 'pedido.cancelado');

        $this->assertDatabaseHas('mensajes_enrutamiento', [
            'correlation_id' => 'practica-32-caso-03',
            'estado' => 'publicado',
            'destino' => 'pedidos.cancelados',
        ]);
    }

    public function test_caso_4_tipo_desconocido_se_envia_a_no_enrutables(): void
    {
        $this->publicadorQueEspera('pedido.no_enrutable');

        $response = $this->postJson('/api/v1/mensajes/enrutar', $this->mensaje('pedido.desconocido', 'pendiente', [
            'correlation_id' => 'practica-32-caso-04',
        ]));

        $response->assertStatus(202)
            ->assertJsonPath('data.estado', 'no_enrutable')
            ->assertJsonPath('data.destino', 'pedidos.no_enrutables')
            ->assertJsonPath('data.routing_key', 'pedido.no_enrutable');

        $this->assertDatabaseHas('mensajes_enrutamiento', [
            'correlation_id' => 'practica-32-caso-04',
            'tipo' => 'pedido.desconocido',
            'estado' => 'no_enrutable',
            'destino' => 'pedidos.no_enrutables',
        ]);
    }

    public function test_caso_5_mensaje_filtrado_no_se_publica(): void
    {
        $mock = Mockery::mock(PublicadorEnrutado::class);
        $mock->shouldNotReceive('publicarEn');
        $this->app->instance(PublicadorEnrutado::class, $mock);

        $response = $this->postJson('/api/v1/mensajes/enrutar', $this->mensaje('pedido.confirmado', 'cancelado', [
            'correlation_id' => 'practica-32-caso-05',
        ]));

        $response->assertStatus(409)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.estado', 'filtrado')
            ->assertJsonPath('data.publicado', false);

        $this->assertStringContainsString(
            'no corresponde',
            (string) $response->json('data.motivo')
        );

        $this->assertDatabaseHas('mensajes_enrutamiento', [
            'correlation_id' => 'practica-32-caso-05',
            'estado' => 'filtrado',
            'filtro_resultado' => 'rechazado',
            'destino' => null,
        ]);
    }

    public function test_caso_6_mensaje_sin_prioridad_retorna_422_y_no_enruta(): void
    {
        $mock = Mockery::mock(PublicadorEnrutado::class);
        $mock->shouldNotReceive('publicarEn');
        $this->app->instance(PublicadorEnrutado::class, $mock);

        $mensaje = $this->mensaje('pedido.creado', 'pendiente', [
            'correlation_id' => 'practica-32-caso-06',
        ]);
        unset($mensaje['prioridad']);

        $response = $this->postJson('/api/v1/mensajes/enrutar', $mensaje);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['errors' => ['prioridad']]);

        $this->assertDatabaseCount('mensajes_enrutamiento', 0);
    }

    public function test_conserva_correlation_id_y_permite_consultar_trazabilidad(): void
    {
        $this->publicadorQueEspera('pedido.creado');

        $mensaje = $this->mensaje('pedido.creado', 'pendiente', [
            'correlation_id' => 'practica-32-trazabilidad',
        ]);

        $this->postJson('/api/v1/mensajes/enrutar', $mensaje)->assertStatus(202);

        $this->getJson('/api/v1/mensajes/enrutamiento/correlacion/practica-32-trazabilidad')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.message_id', $mensaje['id'])
            ->assertJsonPath('data.0.correlation_id', 'practica-32-trazabilidad');

        $this->getJson('/api/v1/mensajes/enrutamiento/' . $mensaje['id'])
            ->assertStatus(200)
            ->assertJsonPath('data.correlation_id', 'practica-32-trazabilidad')
            ->assertJsonPath('data.publicado', true);
    }

    public function test_error_de_transporte_retorna_503_y_registra_fallo(): void
    {
        $mock = Mockery::mock(PublicadorEnrutado::class);
        $mock->shouldReceive('publicarEn')->once()->andThrow(new \RuntimeException('broker no disponible'));
        $this->app->instance(PublicadorEnrutado::class, $mock);

        $response = $this->postJson('/api/v1/mensajes/enrutar', $this->mensaje('pedido.creado', 'pendiente', [
            'correlation_id' => 'practica-32-transporte',
        ]));

        $response->assertStatus(503)
            ->assertJsonPath('success', false)
            ->assertJsonPath('data.estado', 'error_transporte');

        $this->assertDatabaseHas('mensajes_enrutamiento', [
            'correlation_id' => 'practica-32-transporte',
            'estado' => 'fallido',
        ]);
    }

    public function test_mismo_id_no_se_publica_dos_veces(): void
    {
        $this->publicadorQueEspera('pedido.creado', 1);

        $mensaje = $this->mensaje('pedido.creado', 'pendiente', [
            'correlation_id' => 'practica-32-idempotencia',
        ]);

        $this->postJson('/api/v1/mensajes/enrutar', $mensaje)->assertStatus(202);

        $this->postJson('/api/v1/mensajes/enrutar', $mensaje)
            ->assertStatus(200)
            ->assertJsonPath('data.estado', 'duplicado')
            ->assertJsonPath('data.publicado', false);
    }

    public function test_pedido_inexistente_retorna_422(): void
    {
        $mock = Mockery::mock(PublicadorEnrutado::class);
        $mock->shouldNotReceive('publicarEn');
        $this->app->instance(PublicadorEnrutado::class, $mock);

        $mensaje = $this->mensaje('pedido.creado', 'pendiente');
        $mensaje['datos']['pedido_id'] = 999999;

        $this->postJson('/api/v1/mensajes/enrutar', $mensaje)
            ->assertStatus(422)
            ->assertJsonStructure(['errors' => ['datos.pedido_id']]);
    }

    public function test_endpoint_requiere_autenticacion(): void
    {
        $this->withoutHeader('Authorization')
            ->postJson('/api/v1/mensajes/enrutar', $this->mensaje('pedido.creado', 'pendiente'))
            ->assertStatus(401);
    }
}
