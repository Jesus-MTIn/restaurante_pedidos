<?php

namespace Tests\Feature;

use App\Contracts\PublicadorEnrutado;
use App\Models\MensajeEnrutamiento;
use App\Services\Mensajeria\Consumidores\PedidoCreadoConsumer;
use App\Services\Mensajeria\EnrutadorMensajes;
use App\Services\Mensajeria\RabbitMQRoutingPublisher;
use App\Services\Mensajeria\RabbitMQTopology;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PedidosPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Connection\AMQPStreamConnection;
use Tests\TestCase;
use Throwable;

/**
 * Prueba de integracion REAL con RabbitMQ.
 *
 * No se ejecuta por defecto. Para habilitarla:
 *
 *   $env:RABBITMQ_INTEGRATION_TEST="true"
 *   php artisan test --filter=RabbitMQEnrutamientoIntegracionTest
 *
 * Requiere RabbitMQ levantado con docker compose up -d.
 */
class RabbitMQEnrutamientoIntegracionTest extends TestCase
{
    use RefreshDatabase;

    private ?AMQPStreamConnection $connection = null;

    private ?AMQPChannel $channel = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (! env('RABBITMQ_INTEGRATION_TEST', false)) {
            $this->markTestSkipped('Defina RABBITMQ_INTEGRATION_TEST=true y levante RabbitMQ para ejecutar esta prueba real.');
        }

        $this->seed(DatabaseSeeder::class);
        $this->seed(PedidosPruebaSeeder::class);

        $config = config('rabbitmq');

        try {
            $this->connection = new AMQPStreamConnection(
                $config['host'],
                $config['port'],
                $config['user'],
                $config['password'],
                $config['vhost']
            );
            $this->channel = $this->connection->channel();
            (new RabbitMQTopology())->declarar($this->channel);
        } catch (Throwable $e) {
            $this->markTestSkipped('RabbitMQ no disponible: ' . $e->getMessage());
        }
    }

    protected function tearDown(): void
    {
        if ($this->channel !== null) {
            try {
                $this->channel->close();
            } catch (Throwable $e) {
            }
        }

        if ($this->connection !== null) {
            try {
                $this->connection->close();
            } catch (Throwable $e) {
            }
        }

        parent::tearDown();
    }

    public function test_flujo_real_publica_y_consume_en_pedidos_creados(): void
    {
        $this->app->instance(PublicadorEnrutado::class, app(RabbitMQRoutingPublisher::class));

        $mensaje = [
            'id' => (string) Str::uuid(),
            'tipo' => 'pedido.creado',
            'prioridad' => 'media',
            'correlation_id' => 'practica-32-integracion-real-' . Str::uuid(),
            'datos' => [
                'pedido_id' => 1,
                'estado' => 'pendiente',
            ],
        ];

        $resultado = app(EnrutadorMensajes::class)->enrutar($mensaje);

        $this->assertSame('publicado', $resultado['estado']);
        $this->assertSame('pedidos.creados', $resultado['destino']);

        $recibido = null;

        for ($i = 0; $i < 20; $i++) {
            $amqpMessage = $this->channel->basic_get('pedidos.creados', false);

            if ($amqpMessage === null) {
                break;
            }

            $data = json_decode($amqpMessage->getBody(), true);

            if (($data['id'] ?? null) === $mensaje['id']) {
                $recibido = $data;
                $this->channel->basic_ack($amqpMessage->delivery_info['delivery_tag']);
                break;
            }

            // No consumir mensajes ajenos: se devuelven a la cola.
            $this->channel->basic_reject($amqpMessage->delivery_info['delivery_tag'], true);
        }

        $this->assertNotNull($recibido, 'El mensaje no llego a pedidos.creados.');
        $this->assertSame($mensaje['correlation_id'], $recibido['correlation_id']);

        app(PedidoCreadoConsumer::class)->procesar($recibido);

        $this->assertDatabaseHas('mensajes_enrutamiento', [
            'message_id' => $mensaje['id'],
            'estado' => MensajeEnrutamiento::ESTADO_PROCESADO,
            'consumidor' => PedidoCreadoConsumer::NOMBRE,
        ]);
    }
}
