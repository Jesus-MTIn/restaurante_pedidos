<?php

namespace Tests\Feature;

use App\Contracts\PublicadorMensajes;
use App\Models\Pedido;
use App\Models\ProcesamientoMensaje;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;
use Database\Seeders\DatabaseSeeder;

class MensajeriaApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->seed(\Database\Seeders\PedidosPruebaSeeder::class);
        $this->withBasicAuth('cliente1@estacionburger.test', 'password');
    }

    public function test_asincrona_valida_retorna_202_y_genera_correlation_id(): void
    {
        $mock = Mockery::mock(PublicadorMensajes::class);
        $mock->shouldReceive('publicar')->once();
        $this->app->instance(PublicadorMensajes::class, $mock);

        $response = $this->postJson('/api/v1/pedidos/1/notificacion-asincrona');

        $response->assertStatus(202)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.estado', 'pendiente');

        $this->assertNotEmpty($response->json('data.message_id'));
        $this->assertNotEmpty($response->json('data.correlation_id'));
    }

    public function test_asincrona_preserva_correlation_id_proporcionado(): void
    {
        $mock = Mockery::mock(PublicadorMensajes::class);
        $mock->shouldReceive('publicar')->once();
        $this->app->instance(PublicadorMensajes::class, $mock);

        $cid = '11111111-2222-3333-4444-555555555555';

        $response = $this->postJson('/api/v1/pedidos/1/notificacion-asincrona', [
            'correlation_id' => $cid,
        ]);

        $response->assertStatus(202)
            ->assertJsonPath('data.correlation_id', $cid);
    }

    public function test_asincrona_pedido_inexistente_retorna_404(): void
    {
        $mock = Mockery::mock(PublicadorMensajes::class);
        $mock->shouldNotReceive('publicar');
        $this->app->instance(PublicadorMensajes::class, $mock);

        $response = $this->postJson('/api/v1/pedidos/999/notificacion-asincrona');

        $response->assertStatus(404);
    }

    public function test_asincrona_correlation_id_invalido_retorna_422(): void
    {
        $mock = Mockery::mock(PublicadorMensajes::class);
        $mock->shouldNotReceive('publicar');
        $this->app->instance(PublicadorMensajes::class, $mock);

        $response = $this->postJson('/api/v1/pedidos/1/notificacion-asincrona', [
            'correlation_id' => str_repeat('a', 101),
        ]);

        $response->assertStatus(422);
    }

    public function test_fallo_broker_retorna_503(): void
    {
        $mock = Mockery::mock(PublicadorMensajes::class);
        $mock->shouldReceive('publicar')->once()->andThrow(new \RuntimeException('broker down'));
        $this->app->instance(PublicadorMensajes::class, $mock);

        $response = $this->postJson('/api/v1/pedidos/1/notificacion-asincrona');

        $response->assertStatus(503)
            ->assertJsonPath('success', false);
    }

    public function test_sincrona_retorna_200_y_completado(): void
    {
        $response = $this->postJson('/api/v1/pedidos/1/notificacion-sincrona');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.estado', 'completado');

        $this->assertDatabaseHas('procesamientos_mensaje', [
            'estado_procesamiento' => 'completado',
        ]);
    }

    public function test_consulta_estado_por_correlation_id(): void
    {
        $mock = Mockery::mock(PublicadorMensajes::class);
        $mock->shouldReceive('publicar')->once();
        $this->app->instance(PublicadorMensajes::class, $mock);

        $cid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
        $this->postJson('/api/v1/pedidos/1/notificacion-asincrona', [
            'correlation_id' => $cid,
        ]);

        $response = $this->getJson("/api/v1/mensajes/{$cid}/estado");

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.correlation_id', $cid)
            ->assertJsonPath('data.estado_procesamiento', 'pendiente');
    }

    public function test_idempotencia_no_reprocesa_mensaje_completado(): void
    {
        $mock = Mockery::mock(PublicadorMensajes::class);
        $mock->shouldReceive('publicar')->once();
        $this->app->instance(PublicadorMensajes::class, $mock);

        $cid = 'idempotencia-cid';
        $async = $this->postJson('/api/v1/pedidos/1/notificacion-asincrona', [
            'correlation_id' => $cid,
        ]);
        $messageId = $async->json('data.message_id');

        $registro = ProcesamientoMensaje::where('message_id', $messageId)->first();
        $registro->estado_procesamiento = ProcesamientoMensaje::ESTADO_COMPLETADO;
        $registro->save();

        $procesador = app(\App\Services\Mensajeria\ProcesadorNotificacionPedido::class);
        $procesador->procesar([
            'message_id' => $messageId,
            'correlation_id' => $cid,
            'tipo' => 'pedido.notificacion_solicitada',
            'ocurrido_en' => now()->toIso8601String(),
            'payload' => ['pedido_id' => 1, 'estado' => 'pendiente'],
        ], $registro->fresh());

        $this->assertDatabaseHas('procesamientos_mensaje', [
            'message_id' => $messageId,
            'estado_procesamiento' => 'completado',
        ]);
    }

    public function test_asincrona_sin_autenticacion_retorna_401(): void
    {
        $response = $this->withoutHeader('Authorization')
            ->postJson('/api/v1/pedidos/1/notificacion-asincrona');

        $response->assertStatus(401);
    }
}
