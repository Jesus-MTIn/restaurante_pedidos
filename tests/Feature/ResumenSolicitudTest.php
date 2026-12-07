<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ResumenSolicitudTest extends TestCase
{
    private function serviciosOk(): void
    {
        Http::fake([
            '*/usuarios/*' => Http::response(['id' => 7, 'nombre' => 'Ana'], 200),
            '*/estados/*' => Http::response(['solicitud_id' => 101, 'estado' => 'pendiente'], 200),
        ]);
    }

    public function test_resumen_exitoso(): void
    {
        $this->serviciosOk();

        $response = $this->getJson('/api/resumen-solicitud/101');

        $response->assertStatus(200)
            ->assertJsonPath('solicitud_id', 101)
            ->assertJsonPath('usuario.id', 7)
            ->assertJsonPath('usuario.nombre', 'Ana')
            ->assertJsonPath('estado', 'pendiente');

        $this->assertNotNull($response->json('correlation_id'));
    }

    public function test_fallo_servicio_usuarios_http_500(): void
    {
        Http::fake([
            '*/usuarios/*' => Http::response(['error' => 'boom'], 500),
            '*/estados/*' => Http::response(['solicitud_id' => 101, 'estado' => 'pendiente'], 200),
        ]);

        $response = $this->getJson('/api/resumen-solicitud/101');

        $response->assertStatus(502)
            ->assertJsonPath('mensaje', 'No fue posible obtener el resumen de la solicitud.')
            ->assertJsonStructure(['correlation_id']);
    }

    public function test_fallo_servicio_estados_http_404(): void
    {
        Http::fake([
            '*/usuarios/*' => Http::response(['id' => 7, 'nombre' => 'Ana'], 200),
            '*/estados/*' => Http::response(['error' => 'no encontrado'], 404),
        ]);

        $response = $this->getJson('/api/resumen-solicitud/101');

        $response->assertStatus(502)
            ->assertJsonPath('mensaje', 'No fue posible obtener el resumen de la solicitud.');
    }

    public function test_timeout_servicio(): void
    {
        Http::fake([
            '*/usuarios/*' => function () {
                throw new \Illuminate\Http\Client\ConnectionException('Connection timed out');
            },
            '*/estados/*' => Http::response(['solicitud_id' => 101, 'estado' => 'pendiente'], 200),
        ]);

        $response = $this->getJson('/api/resumen-solicitud/101');

        $response->assertStatus(502);
    }

    public function test_correlation_id_existente_se_conserva_y_propaga(): void
    {
        $this->serviciosOk();

        $cid = '123e4567-e89b-42d3-a456-426614174000';

        $response = $this->getJson('/api/resumen-solicitud/101', [
            'X-Correlation-ID' => $cid,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('correlation_id', $cid);

        $this->assertSame($cid, $response->headers->get('X-Correlation-ID'));

        Http::assertSent(function ($request) use ($cid) {
            return $request->hasHeader('X-Correlation-ID', $cid);
        });
    }

    public function test_correlation_id_ausente_se_genera(): void
    {
        $this->serviciosOk();

        $response = $this->getJson('/api/resumen-solicitud/101');

        $response->assertStatus(200);

        $cid = $response->json('correlation_id');
        $this->assertIsString($cid);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9\-]{8,64}$/', $cid);
        $this->assertSame($cid, $response->headers->get('X-Correlation-ID'));
    }

    public function test_json_invalido_servicio(): void
    {
        Http::fake([
            '*/usuarios/*' => Http::response('{invalido', 200, ['Content-Type' => 'application/json']),
            '*/estados/*' => Http::response(['solicitud_id' => 101, 'estado' => 'pendiente'], 200),
        ]);

        $response = $this->getJson('/api/resumen-solicitud/101');

        $response->assertStatus(502)
            ->assertJsonPath('mensaje', 'No fue posible obtener el resumen de la solicitud.');
    }

    public function test_respuesta_502_no_expone_trazas(): void
    {
        Http::fake([
            '*/usuarios/*' => Http::response(['error' => 'boom'], 500),
            '*/estados/*' => Http::response(['solicitud_id' => 101, 'estado' => 'pendiente'], 200),
        ]);

        $response = $this->getJson('/api/resumen-solicitud/101');

        $response->assertStatus(502);
        $json = $response->json();
        $this->assertArrayNotHasKey('trace', $json);
        $this->assertArrayNotHasKey('exception', $json);
    }
}
