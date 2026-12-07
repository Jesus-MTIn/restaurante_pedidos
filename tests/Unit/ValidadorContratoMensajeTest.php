<?php

namespace Tests\Unit;

use App\Services\Mensajeria\ValidadorContratoMensaje;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PedidosPruebaSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ValidadorContratoMensajeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->seed(PedidosPruebaSeeder::class);
    }

    private function mensaje(array $overrides = []): array
    {
        return array_merge([
            'id' => '550e8400-e29b-41d4-a716-446655440000',
            'tipo' => 'pedido.creado',
            'prioridad' => 'media',
            'correlation_id' => 'practica-32-validacion',
            'datos' => [
                'pedido_id' => 1,
                'estado' => 'pendiente',
            ],
        ], $overrides);
    }

    public function test_acepta_contrato_valido(): void
    {
        $validado = (new ValidadorContratoMensaje())->validar($this->mensaje());

        $this->assertSame('pedido.creado', $validado['tipo']);
        $this->assertSame('media', $validado['prioridad']);
        $this->assertSame(1, $validado['datos']['pedido_id']);
    }

    public function test_rechaza_mensaje_sin_prioridad(): void
    {
        $mensaje = $this->mensaje();
        unset($mensaje['prioridad']);

        try {
            (new ValidadorContratoMensaje())->validar($mensaje);
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('prioridad', $e->errors());
        }
    }

    public function test_rechaza_prioridad_no_permitida(): void
    {
        try {
            (new ValidadorContratoMensaje())->validar($this->mensaje(['prioridad' => 'urgente']));
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('prioridad', $e->errors());
        }
    }

    public function test_rechaza_id_que_no_es_uuid(): void
    {
        try {
            (new ValidadorContratoMensaje())->validar($this->mensaje(['id' => 'no-es-uuid']));
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('id', $e->errors());
        }
    }

    public function test_rechaza_estado_invalido(): void
    {
        $mensaje = $this->mensaje();
        $mensaje['datos']['estado'] = 'estado_inexistente';

        try {
            (new ValidadorContratoMensaje())->validar($mensaje);
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('datos.estado', $e->errors());
        }
    }

    public function test_rechaza_pedido_inexistente(): void
    {
        $mensaje = $this->mensaje();
        $mensaje['datos']['pedido_id'] = 999999;

        try {
            (new ValidadorContratoMensaje())->validar($mensaje);
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('datos.pedido_id', $e->errors());
        }
    }

    public function test_permite_tipo_desconocido_sin_regla_in(): void
    {
        $validado = (new ValidadorContratoMensaje())->validar($this->mensaje(['tipo' => 'pedido.desconocido']));

        $this->assertSame('pedido.desconocido', $validado['tipo']);
    }

    public function test_rechaza_tipo_con_caracteres_invalidos(): void
    {
        try {
            (new ValidadorContratoMensaje())->validar($this->mensaje(['tipo' => 'Pedido Creado!']));
            $this->fail('Se esperaba ValidationException.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('tipo', $e->errors());
        }
    }
}
