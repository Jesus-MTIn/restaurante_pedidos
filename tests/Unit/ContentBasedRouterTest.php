<?php

namespace Tests\Unit;

use App\Services\Mensajeria\ContentBasedRouter;
use Tests\TestCase;

class ContentBasedRouterTest extends TestCase
{
    public function test_pedido_creado_va_a_pedidos_creados(): void
    {
        $ruta = (new ContentBasedRouter())->resolver('pedido.creado');

        $this->assertTrue($ruta['conocido']);
        $this->assertSame('pedidos.creados', $ruta['destino']);
        $this->assertSame('pedido.creado', $ruta['routing_key']);
    }

    public function test_pedido_confirmado_va_a_pedidos_confirmados(): void
    {
        $ruta = (new ContentBasedRouter())->resolver('pedido.confirmado');

        $this->assertTrue($ruta['conocido']);
        $this->assertSame('pedidos.confirmados', $ruta['destino']);
        $this->assertSame('pedido.confirmado', $ruta['routing_key']);
    }

    public function test_pedido_cancelado_va_a_pedidos_cancelados(): void
    {
        $ruta = (new ContentBasedRouter())->resolver('pedido.cancelado');

        $this->assertTrue($ruta['conocido']);
        $this->assertSame('pedidos.cancelados', $ruta['destino']);
        $this->assertSame('pedido.cancelado', $ruta['routing_key']);
    }

    public function test_tipo_desconocido_va_a_no_enrutables(): void
    {
        $ruta = (new ContentBasedRouter())->resolver('pedido.desconocido');

        $this->assertFalse($ruta['conocido']);
        $this->assertSame('pedidos.no_enrutables', $ruta['destino']);
        $this->assertSame('pedido.no_enrutable', $ruta['routing_key']);
    }

    public function test_exchange_configurado_es_pedidos_routing(): void
    {
        $this->assertSame('pedidos.routing', (new ContentBasedRouter())->exchange());
    }
}
