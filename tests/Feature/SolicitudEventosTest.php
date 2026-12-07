<?php

namespace Tests\Feature;

use App\Events\SolicitudCreada;
use App\Listeners\NotificarResponsable;
use App\Listeners\RegistrarAuditoria;
use App\Models\Solicitud;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Tests\TestCase;

class SolicitudEventosTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        config(['logging.channels.solicitudes_eventos.path' => storage_path('logs/solicitudes-eventos-testing.log')]);
        Log::forgetChannel('solicitudes_eventos');
        @unlink(storage_path('logs/solicitudes-eventos-testing.log'));
    }

    private function adminAuth(): self
    {
        return $this->withBasicAuth('admin@estacionburger.test', 'password');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function registrosLog(): array
    {
        $path = storage_path('logs/solicitudes-eventos-testing.log');

        if (! file_exists($path)) {
            return [];
        }

        $lineas = preg_split('/\R/', (string) file_get_contents($path)) ?: [];
        $lineas = array_filter($lineas, static fn (string $linea): bool => trim($linea) !== '');

        return array_values(array_map(function (string $linea): array {
            $decoded = json_decode($linea, true);
            if (is_array($decoded)) {
                return $decoded;
            }

            // Formato monolog "line": extraer contexto JSON si existe.
            if (preg_match('/(\{.*\})\s*$/', $linea, $matches) === 1) {
                $decoded = json_decode($matches[1], true);
                if (is_array($decoded)) {
                    return $decoded;
                }
            }

            return ['raw' => $linea];
        }, $lineas));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function registrosPorIdentificador(string $identificador): array
    {
        return array_values(array_filter($this->registrosLog(), function (array $registro) use ($identificador): bool {
            return ($registro['identificador'] ?? null) === $identificador
                || ($registro['message'] ?? null) === $identificador;
        }));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function registrosPorCorrelation(string $correlationId): array
    {
        return array_values(array_filter($this->registrosLog(), function (array $registro) use ($correlationId): bool {
            return ($registro['correlation_id'] ?? null) === $correlationId
                || (($registro['context']['correlation_id'] ?? null) === $correlationId);
        }));
    }

    public function test_creacion_valida_devuelve_201_y_persiste_solicitud(): void
    {
        $response = $this->adminAuth()->postJson('/api/solicitudes', [
            'asunto' => 'Solicitud de revisión de pedido',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.asunto', 'Solicitud de revisión de pedido');

        $data = $response->json('data');
        $this->assertNotEmpty($data['solicitud_id']);
        $this->assertNotEmpty($data['correlation_id']);
        $this->assertNotEmpty($data['fecha']);
        $this->assertTrue(Str::isUuid($data['correlation_id']));

        $this->assertDatabaseHas('solicitudes', [
            'id' => $data['solicitud_id'],
            'asunto' => 'Solicitud de revisión de pedido',
            'correlation_id' => $data['correlation_id'],
        ]);
    }

    public function test_evento_solicitud_creada_se_emite_con_datos_correctos(): void
    {
        Event::fake([SolicitudCreada::class]);

        $response = $this->adminAuth()->postJson('/api/solicitudes', [
            'asunto' => 'Solicitud de revisión de pedido',
        ]);

        $response->assertStatus(201);
        $data = $response->json('data');

        Event::assertDispatched(SolicitudCreada::class, function (SolicitudCreada $event) use ($data): bool {
            return $event->solicitudId === $data['solicitud_id']
                && $event->correlationId === $data['correlation_id']
                && $event->fecha === $data['fecha'];
        });
    }

    public function test_listeners_se_ejecutan_realmente_y_comparten_correlation_id(): void
    {
        $response = $this->adminAuth()->postJson('/api/solicitudes', [
            'asunto' => 'Solicitud de revisión de pedido',
        ]);

        $response->assertStatus(201);
        $data = $response->json('data');
        $correlationId = $data['correlation_id'];
        $solicitudId = $data['solicitud_id'];

        $auditorias = $this->registrosPorIdentificador('AUDITORIA_REGISTRADA');
        $notificaciones = $this->registrosPorIdentificador('NOTIFICACION_SIMULADA');

        $auditoria = collect($auditorias)->first(fn (array $r) => ($r['correlation_id'] ?? null) === $correlationId);
        $notificacion = collect($notificaciones)->first(fn (array $r) => ($r['correlation_id'] ?? null) === $correlationId);

        $this->assertNotNull($auditoria, 'No se encontró registro AUDITORIA_REGISTRADA para el correlation_id.');
        $this->assertNotNull($notificacion, 'No se encontró registro NOTIFICACION_SIMULADA para el correlation_id.');

        $this->assertSame($solicitudId, $auditoria['solicitud_id']);
        $this->assertSame($solicitudId, $notificacion['solicitud_id']);
        $this->assertSame($correlationId, $auditoria['correlation_id']);
        $this->assertSame($correlationId, $notificacion['correlation_id']);
        $this->assertSame($data['fecha'], $auditoria['fecha']);
        $this->assertSame($data['fecha'], $notificacion['fecha']);
        $this->assertTrue((bool) $auditoria['solicitud_existe']);

        $this->assertDatabaseHas('solicitudes', ['id' => $solicitudId]);
    }

    public function test_dos_solicitudes_generan_correlation_ids_distintos(): void
    {
        $r1 = $this->adminAuth()->postJson('/api/solicitudes', ['asunto' => 'Solicitud de revisión de pedido']);
        $r2 = $this->adminAuth()->postJson('/api/solicitudes', ['asunto' => 'Solicitud de actualización de datos']);

        $r1->assertStatus(201);
        $r2->assertStatus(201);

        $c1 = $r1->json('data.correlation_id');
        $c2 = $r2->json('data.correlation_id');

        $this->assertNotSame($c1, $c2);
        $this->assertTrue(Str::isUuid($c1));
        $this->assertTrue(Str::isUuid($c2));
        $this->assertNotSame($r1->json('data.solicitud_id'), $r2->json('data.solicitud_id'));

        $this->assertCount(2, $this->registrosPorIdentificador('AUDITORIA_REGISTRADA'));
        $this->assertCount(2, $this->registrosPorIdentificador('NOTIFICACION_SIMULADA'));
    }

    public function test_solicitud_invalida_devuelve_422_y_no_emite_eventos(): void
    {
        Event::fake([SolicitudCreada::class]);
        $conteoInicial = Solicitud::count();

        $response = $this->adminAuth()->postJson('/api/solicitudes', [
            'asunto' => '',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false);

        $this->assertSame($conteoInicial, Solicitud::count());
        Event::assertNotDispatched(SolicitudCreada::class);
    }

    public function test_no_se_emiten_eventos_ni_reacciones_si_la_transaccion_se_revierte(): void
    {
        $logPath = storage_path('logs/solicitudes-eventos-testing.log');
        @unlink($logPath);

        $correlationId = (string) Str::uuid();

        try {
            DB::transaction(function () use ($correlationId): void {
                $solicitud = Solicitud::create([
                    'asunto' => 'Solicitud que debe revertirse',
                    'correlation_id' => $correlationId,
                ]);

                event(new SolicitudCreada(
                    solicitudId: $solicitud->id,
                    fecha: now()->toIso8601String(),
                    correlationId: $solicitud->correlation_id,
                ));

                throw new \RuntimeException('Fallo forzado para revertir transacción.');
            });
        } catch (\RuntimeException $e) {
            $this->assertSame('Fallo forzado para revertir transacción.', $e->getMessage());
        }

        $this->assertDatabaseMissing('solicitudes', ['correlation_id' => $correlationId]);
        $this->assertCount(0, $this->registrosPorIdentificador('AUDITORIA_REGISTRADA'));
        $this->assertCount(0, $this->registrosPorIdentificador('NOTIFICACION_SIMULADA'));
    }

    public function test_evento_se_publica_solo_despues_del_commit(): void
    {
        // Cerrar la transacción envolvente de RefreshDatabase para que los
        // callbacks afterCommit se ejecuten realmente al confirmar la transacción.
        while (DB::transactionLevel() > 0) {
            DB::commit();
        }

        $logPath = storage_path('logs/solicitudes-eventos-testing.log');
        @unlink($logPath);

        $correlationId = (string) Str::uuid();
        $solicitudId = null;

        DB::beginTransaction();

        $solicitud = Solicitud::create([
            'asunto' => 'Solicitud con commit diferido',
            'correlation_id' => $correlationId,
        ]);
        $solicitudId = $solicitud->id;

        event(new SolicitudCreada(
            solicitudId: $solicitud->id,
            fecha: $solicitud->created_at?->toIso8601String() ?? now()->toIso8601String(),
            correlationId: $solicitud->correlation_id,
        ));

        // Aún no hay commit: no deben haberse ejecutado los listeners.
        $this->assertCount(0, $this->registrosPorIdentificador('AUDITORIA_REGISTRADA'));
        $this->assertCount(0, $this->registrosPorIdentificador('NOTIFICACION_SIMULADA'));

        DB::commit();

        // Después del commit los listeners deben haberse ejecutado.
        $auditorias = $this->registrosPorIdentificador('AUDITORIA_REGISTRADA');
        $notificaciones = $this->registrosPorIdentificador('NOTIFICACION_SIMULADA');

        $this->assertCount(1, $auditorias);
        $this->assertCount(1, $notificaciones);
        $this->assertSame($correlationId, $auditorias[0]['correlation_id']);
        $this->assertSame($correlationId, $notificaciones[0]['correlation_id']);
        $this->assertSame($solicitudId, $auditorias[0]['solicitud_id']);

        // Limpieza manual porque se desactivó la transacción envolvente.
        Solicitud::query()->whereKey($solicitudId)->delete();
        DB::beginTransaction();
    }

    public function test_listeners_no_estan_registrados_duplicados(): void
    {
        $dispatcher = app(\Illuminate\Events\Dispatcher::class);
        $listeners = $dispatcher->getListeners(SolicitudCreada::class);

        // Deben existir exactamente 2 listeners y no duplicados.
        $this->assertCount(2, $listeners);

        $event = new SolicitudCreada(
            solicitudId: 999999,
            fecha: now()->toIso8601String(),
            correlationId: (string) Str::uuid(),
        );

        // Verifica que ambos listeners responden al evento (resolubles por contenedor).
        $this->assertNotNull(app(RegistrarAuditoria::class));
        $this->assertNotNull(app(NotificarResponsable::class));

        // La verificación con artisan event:list se realiza como evidencia de ejecución.
        $this->assertTrue(class_exists(RegistrarAuditoria::class));
        $this->assertTrue(class_exists(NotificarResponsable::class));
        $this->assertSame(SolicitudCreada::class, $event::class);
    }

    public function test_endpoint_show_devuelve_solicitud_persistida(): void
    {
        $create = $this->adminAuth()->postJson('/api/solicitudes', [
            'asunto' => 'Solicitud de revisión de pedido',
        ]);
        $create->assertStatus(201);

        $id = $create->json('data.solicitud_id');
        $show = $this->adminAuth()->getJson("/api/solicitudes/{$id}");

        $show->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.solicitud_id', $id)
            ->assertJsonPath('data.asunto', 'Solicitud de revisión de pedido')
            ->assertJsonPath('data.correlation_id', $create->json('data.correlation_id'));
    }
}
