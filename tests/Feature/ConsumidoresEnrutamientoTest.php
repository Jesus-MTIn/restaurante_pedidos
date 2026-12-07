<?php

namespace Tests\Feature;

use App\Contracts\PublicadorEnrutado;
use App\Models\MensajeEnrutamiento;
use App\Services\Mensajeria\Consumidores\MensajeNoEnrutableConsumer;
use App\Services\Mensajeria\Consumidores\PedidoCanceladoConsumer;
use App\Services\Mensajeria\Consumidores\PedidoConfirmadoConsumer;
use App\Services\Mensajeria\Consumidores\PedidoCreadoConsumer;
use App\Services\Mensajeria\EnrutadorMensajes;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PedidosPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class ConsumidoresEnrutamientoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->seed(PedidosPruebaSeeder::class);

        $this->app->instance(PublicadorEnrutado::class, new class implements PublicadorEnrutado {
            public function publicarEn(array $mensaje, string $exchange, string $routingKey): void
            {
            }
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function publicar(string $tipo, string $estado, string $correlationId = 'practica-32-consumidor'): array
    {
        $mensaje = [
            'id' => (string) Str::uuid(),
            'tipo' => $tipo,
            'prioridad' => 'media',
            'correlation_id' => $correlationId,
            'datos' => [
                'pedido_id' => 1,
                'estado' => $estado,
                'codigo' => 'PED-PRUEBA-C1-1',
            ],
        ];

        app(EnrutadorMensajes::class)->enrutar($mensaje);

        return $mensaje;
    }

    public function test_pedido_creado_consumer_procesa_su_mensaje(): void
    {
        $mensaje = $this->publicar('pedido.creado', 'pendiente');

        app(PedidoCreadoConsumer::class)->procesar($mensaje);

        $registro = MensajeEnrutamiento::where('message_id', $mensaje['id'])->firstOrFail();

        $this->assertSame(MensajeEnrutamiento::ESTADO_PROCESADO, $registro->estado);
        $this->assertSame(PedidoCreadoConsumer::NOMBRE, $registro->consumidor);
        $this->assertSame($mensaje['correlation_id'], $registro->correlation_id);
        $this->assertStringContainsString('PED-PRUEBA-C1-1', (string) $registro->resultado_procesamiento);
    }

    public function test_pedido_confirmado_consumer_procesa_su_mensaje(): void
    {
        $mensaje = $this->publicar('pedido.confirmado', 'confirmado');

        app(PedidoConfirmadoConsumer::class)->procesar($mensaje);

        $registro = MensajeEnrutamiento::where('message_id', $mensaje['id'])->firstOrFail();

        $this->assertSame(MensajeEnrutamiento::ESTADO_PROCESADO, $registro->estado);
        $this->assertSame(PedidoConfirmadoConsumer::NOMBRE, $registro->consumidor);
        $this->assertStringContainsString('confirmado', (string) $registro->resultado_procesamiento);
    }

    public function test_pedido_cancelado_consumer_procesa_su_mensaje(): void
    {
        $mensaje = $this->publicar('pedido.cancelado', 'cancelado');

        app(PedidoCanceladoConsumer::class)->procesar($mensaje);

        $registro = MensajeEnrutamiento::where('message_id', $mensaje['id'])->firstOrFail();

        $this->assertSame(MensajeEnrutamiento::ESTADO_PROCESADO, $registro->estado);
        $this->assertSame(PedidoCanceladoConsumer::NOMBRE, $registro->consumidor);
        $this->assertStringContainsString('cancelado', (string) $registro->resultado_procesamiento);
    }

    public function test_consumer_rechaza_un_tipo_que_no_le_corresponde(): void
    {
        $mensaje = $this->publicar('pedido.creado', 'pendiente');

        try {
            app(PedidoConfirmadoConsumer::class)->procesar($mensaje);
            $this->fail('Se esperaba RuntimeException.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('inesperado', $e->getMessage());
        }

        $this->assertDatabaseHas('mensajes_enrutamiento', [
            'message_id' => $mensaje['id'],
            'estado' => 'publicado',
            'consumidor' => null,
        ]);
    }

    public function test_consumer_es_idempotente(): void
    {
        $mensaje = $this->publicar('pedido.creado', 'pendiente');
        $consumer = app(PedidoCreadoConsumer::class);

        $consumer->procesar($mensaje);
        $primeraFecha = MensajeEnrutamiento::where('message_id', $mensaje['id'])->firstOrFail()->fecha_procesamiento;

        $consumer->procesar($mensaje);

        $registro = MensajeEnrutamiento::where('message_id', $mensaje['id'])->firstOrFail();

        $this->assertSame(MensajeEnrutamiento::ESTADO_PROCESADO, $registro->estado);
        $this->assertTrue($primeraFecha->equalTo($registro->fecha_procesamiento));
    }

    public function test_consumer_no_enrutable_deja_el_mensaje_en_revision(): void
    {
        $mensaje = $this->publicar('pedido.desconocido', 'pendiente');

        app(MensajeNoEnrutableConsumer::class)->procesar($mensaje);

        $registro = MensajeEnrutamiento::where('message_id', $mensaje['id'])->firstOrFail();

        $this->assertSame(MensajeEnrutamiento::ESTADO_EN_REVISION, $registro->estado);
        $this->assertSame(MensajeNoEnrutableConsumer::NOMBRE, $registro->consumidor);
        $this->assertStringContainsString('revision', (string) $registro->resultado_procesamiento);
    }
}
