<?php

namespace Tests\Unit;

use App\Services\Mensajeria\MessageFilter;
use Tests\TestCase;

class MessageFilterTest extends TestCase
{
    private function mensaje(string $tipo, string $estado): array
    {
        return [
            'id' => '550e8400-e29b-41d4-a716-446655440000',
            'tipo' => $tipo,
            'prioridad' => 'media',
            'correlation_id' => 'practica-32-filtro',
            'datos' => ['pedido_id' => 1, 'estado' => $estado],
        ];
    }

    public function test_acepta_pedido_creado_en_estado_pendiente(): void
    {
        $resultado = (new MessageFilter())->evaluar($this->mensaje('pedido.creado', 'pendiente'));

        $this->assertTrue($resultado['aceptado']);
        $this->assertSame('pendiente', $resultado['estado_esperado']);
    }

    public function test_acepta_pedido_confirmado_en_estado_confirmado(): void
    {
        $this->assertTrue((new MessageFilter())->evaluar($this->mensaje('pedido.confirmado', 'confirmado'))['aceptado']);
    }

    public function test_acepta_pedido_cancelado_en_estado_cancelado(): void
    {
        $this->assertTrue((new MessageFilter())->evaluar($this->mensaje('pedido.cancelado', 'cancelado'))['aceptado']);
    }

    public function test_rechaza_confirmado_con_estado_cancelado(): void
    {
        $resultado = (new MessageFilter())->evaluar($this->mensaje('pedido.confirmado', 'cancelado'));

        $this->assertFalse($resultado['aceptado']);
        $this->assertSame('coherencia_tipo_estado', $resultado['regla']);
        $this->assertStringContainsString('confirmado', (string) $resultado['motivo']);
    }

    public function test_rechaza_creado_con_estado_confirmado(): void
    {
        $this->assertFalse((new MessageFilter())->evaluar($this->mensaje('pedido.creado', 'confirmado'))['aceptado']);
    }

    public function test_permite_tipo_desconocido_para_que_el_router_lo_registre(): void
    {
        $resultado = (new MessageFilter())->evaluar($this->mensaje('pedido.desconocido', 'pendiente'));

        $this->assertTrue($resultado['aceptado']);
        $this->assertSame('tipo_no_reconocido_se_permite_para_revision', $resultado['regla']);
    }
}
