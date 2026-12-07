<?php

namespace Database\Seeders;

use App\Models\Cliente;
use App\Models\DetallePedido;
use App\Models\DireccionEntrega;
use App\Models\Pedido;
use App\Models\Producto;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class PedidosPruebaSeeder extends Seeder
{
    private const COSTO_ENTREGA = 2.50;

    public function run(): void
    {
        // Asegurar clientes minimos (sin duplicar)
        $cliente1 = Cliente::firstOrCreate(
            ['correo_electronico' => 'juan.perez@example.com'],
            ['nombre' => 'Juan Pérez', 'telefono' => '0991234567']
        );

        $cliente2 = Cliente::firstOrCreate(
            ['correo_electronico' => 'maria.gomez@example.com'],
            ['nombre' => 'María Gómez', 'telefono' => '0987654321']
        );

        // Asegurar productos disponibles (sin duplicar)
        $pHamburguesaClasica = Producto::firstOrCreate(
            ['nombre' => 'Hamburguesa Clásica'],
            ['descripcion' => 'Hamburguesa con carne, lechuga, tomate y queso', 'precio' => 5.50, 'disponibilidad' => true]
        );

        $pHamburguesaDoble = Producto::firstOrCreate(
            ['nombre' => 'Hamburguesa Doble'],
            ['descripcion' => 'Doble carne, doble queso y tocino', 'precio' => 8.00, 'disponibilidad' => true]
        );

        $pPapasFritas = Producto::firstOrCreate(
            ['nombre' => 'Papas Fritas'],
            ['descripcion' => 'Porción de papas fritas crujientes', 'precio' => 2.50, 'disponibilidad' => true]
        );

        $pGaseosa = Producto::firstOrCreate(
            ['nombre' => 'Gaseosa'],
            ['descripcion' => 'Bebida gaseosa 500ml', 'precio' => 1.50, 'disponibilidad' => true]
        );

        // Asegurar usuarios de prueba (sin duplicar ni cambiar credenciales existentes)
        User::firstOrCreate(
            ['email' => 'admin@estacionburger.test'],
            ['name' => 'Administrador', 'password' => Hash::make('password'), 'role' => 'admin', 'cliente_id' => null]
        );

        User::firstOrCreate(
            ['email' => 'cliente1@estacionburger.test'],
            ['name' => 'Usuario Cliente Uno', 'password' => Hash::make('password'), 'role' => 'user', 'cliente_id' => $cliente1->id]
        );

        User::firstOrCreate(
            ['email' => 'cliente2@estacionburger.test'],
            ['name' => 'Usuario Cliente Dos', 'password' => Hash::make('password'), 'role' => 'user', 'cliente_id' => $cliente2->id]
        );

        // Definicion de pedidos ficticios
        $pedidos = [
            // Cliente 1
            [
                'codigo' => 'PED-PRUEBA-C1-1',
                'cliente_id' => $cliente1->id,
                'estado' => 'pendiente',
                'productos' => [
                    ['producto' => $pHamburguesaClasica, 'cantidad' => 2],
                    ['producto' => $pPapasFritas, 'cantidad' => 1],
                ],
                'entrega' => [
                    'direccion' => 'Av. Principal 123, sector Centro',
                    'referencia' => 'Casa blanca, porton negro',
                    'observaciones' => 'Entregar en entrada principal',
                    'latitud' => -0.94886,
                    'longitud' => -80.63806,
                ],
            ],
            [
                'codigo' => 'PED-PRUEBA-C1-2',
                'cliente_id' => $cliente1->id,
                'estado' => 'confirmado',
                'productos' => [
                    ['producto' => $pHamburguesaDoble, 'cantidad' => 1],
                    ['producto' => $pGaseosa, 'cantidad' => 2],
                ],
                'entrega' => [
                    'direccion' => 'Calle Secundaria 456, sector Norte',
                    'referencia' => 'Edificio azul, apto 2B',
                    'observaciones' => 'Llamar al llegar',
                    'latitud' => -0.95010,
                    'longitud' => -80.64020,
                ],
            ],
            [
                'codigo' => 'PED-PRUEBA-C1-3',
                'cliente_id' => $cliente1->id,
                'estado' => 'en_preparacion',
                'productos' => [
                    ['producto' => $pHamburguesaClasica, 'cantidad' => 1],
                    ['producto' => $pPapasFritas, 'cantidad' => 2],
                    ['producto' => $pGaseosa, 'cantidad' => 1],
                ],
                'entrega' => [
                    'direccion' => 'Av. del Sol 789, sector Sur',
                    'referencia' => 'Casa con jardin frontal',
                    'observaciones' => 'Dejar en recepcion',
                    'latitud' => -0.94500,
                    'longitud' => -80.63500,
                ],
            ],
            // Cliente 2
            [
                'codigo' => 'PED-PRUEBA-C2-1',
                'cliente_id' => $cliente2->id,
                'estado' => 'pendiente',
                'productos' => [
                    ['producto' => $pHamburguesaClasica, 'cantidad' => 3],
                ],
                'entrega' => [
                    'direccion' => 'Pasaje Los Rosales 12, sector Este',
                    'referencia' => 'Casa esquina, puerta verde',
                    'observaciones' => 'Entregar antes de las 18:00',
                    'latitud' => -0.94720,
                    'longitud' => -80.63910,
                ],
            ],
            [
                'codigo' => 'PED-PRUEBA-C2-2',
                'cliente_id' => $cliente2->id,
                'estado' => 'en_camino',
                'productos' => [
                    ['producto' => $pHamburguesaDoble, 'cantidad' => 2],
                    ['producto' => $pPapasFritas, 'cantidad' => 1],
                ],
                'entrega' => [
                    'direccion' => 'Calle Larga 321, sector Oeste',
                    'referencia' => 'Local comercial frente al parque',
                    'observaciones' => 'Recoger en mostrador',
                    'latitud' => -0.94950,
                    'longitud' => -80.63700,
                ],
            ],
            [
                'codigo' => 'PED-PRUEBA-C2-3',
                'cliente_id' => $cliente2->id,
                'estado' => 'entregado',
                'productos' => [
                    ['producto' => $pGaseosa, 'cantidad' => 4],
                    ['producto' => $pPapasFritas, 'cantidad' => 1],
                ],
                'entrega' => [
                    'direccion' => 'Av. del Rio 654, sector Centro',
                    'referencia' => 'Apartamento 3C',
                    'observaciones' => 'Dejar con conserje',
                    'latitud' => -0.94630,
                    'longitud' => -80.64100,
                ],
            ],
        ];

        DB::transaction(function () use ($pedidos) {
            foreach ($pedidos as $data) {
                // Idempotencia: no duplicar si el codigo ya existe
                if (Pedido::where('codigo', $data['codigo'])->exists()) {
                    continue;
                }

                $subtotal = 0;

                $pedido = Pedido::create([
                    'codigo' => $data['codigo'],
                    'cliente_id' => $data['cliente_id'],
                    'estado' => $data['estado'],
                    'subtotal' => 0,
                    'costo_entrega' => self::COSTO_ENTREGA,
                    'total' => 0,
                ]);

                foreach ($data['productos'] as $item) {
                    $producto = $item['producto'];
                    $cantidad = (int) $item['cantidad'];
                    $precioUnitario = (float) $producto->precio;
                    $subtotalItem = $precioUnitario * $cantidad;

                    DetallePedido::create([
                        'pedido_id' => $pedido->id,
                        'producto_id' => $producto->id,
                        'cantidad' => $cantidad,
                        'precio_unitario' => $precioUnitario,
                        'subtotal' => $subtotalItem,
                    ]);

                    $subtotal += $subtotalItem;
                }

                DireccionEntrega::create([
                    'pedido_id' => $pedido->id,
                    'direccion' => $data['entrega']['direccion'],
                    'referencia' => $data['entrega']['referencia'] ?? null,
                    'observaciones' => $data['entrega']['observaciones'] ?? null,
                    'latitud' => $data['entrega']['latitud'],
                    'longitud' => $data['entrega']['longitud'],
                ]);

                $pedido->subtotal = $subtotal;
                $pedido->total = $subtotal + self::COSTO_ENTREGA;
                $pedido->save();
            }
        });
    }
}
