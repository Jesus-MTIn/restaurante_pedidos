<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\MensajeEnrutamientoController;
use App\Http\Controllers\Api\V1\NotificacionPedidoController;
use App\Http\Controllers\Api\V1\PedidoController;
use App\Http\Controllers\Api\V1\ResumenSolicitudController;
use App\Http\Controllers\Api\V1\SolicitudController;

Route::get('health', function () {
    return response()->json([
        'status' => 'ok',
        'instance_id' => config('observability.instance_id', 'local'),
    ]);
});

Route::get('ready', function () {
    $instanceId = config('observability.instance_id', 'local');
    $previousTimeout = ini_get('default_socket_timeout');
    ini_set('default_socket_timeout', '2');

    try {
        $connection = DB::connection('pgsql');
        $connection->getPdo();
        $connection->select('SELECT 1');

        return response()->json([
            'ready' => true,
            'instance_id' => $instanceId,
        ], 200);
    } catch (\Throwable $e) {
        try {
            DB::disconnect('pgsql');
        } catch (\Throwable $disconnectException) {
            // Ignorar errores al cerrar conexión durante un fallo de readiness.
        }

        Log::warning('readiness_db_check_failed', [
            'correlation_id' => request()->attributes->get('correlation_id'),
            'instance_id' => $instanceId,
            'route' => '/api/ready',
            'result' => 'not_ready',
        ]);

        return response()->json([
            'ready' => false,
            'instance_id' => $instanceId,
        ], 503);
    } finally {
        ini_set('default_socket_timeout', (string) $previousTimeout);
    }
});

// Practica 3.4: arquitectura reactiva y de eventos
Route::middleware('auth.basic')->group(function () {
    Route::post('solicitudes', [SolicitudController::class, 'store']);
    Route::get('solicitudes/{id}', [SolicitudController::class, 'show']);
});

Route::prefix('v1')->middleware('auth.basic')->group(function () {
    Route::post('pedidos', [PedidoController::class, 'store']);
    Route::post('pedidos/origen-a', [PedidoController::class, 'storeOrigenA']);
    Route::post('pedidos/origen-b', [PedidoController::class, 'storeOrigenB']);
    Route::get('pedidos/{id}', [PedidoController::class, 'show']);
    Route::patch('pedidos/{id}/estado', [PedidoController::class, 'actualizarEstado']);
    Route::post('pedidos/{id}/notificacion-asincrona', [NotificacionPedidoController::class, 'asincrona']);
    Route::post('pedidos/{id}/notificacion-sincrona', [NotificacionPedidoController::class, 'sincrona']);
    Route::get('mensajes/{correlation_id}/estado', [NotificacionPedidoController::class, 'estado']);

    // Practica 3.2: enrutamiento y filtrado (solo local/testing)
    Route::post('mensajes/enrutar', [MensajeEnrutamientoController::class, 'store']);
    Route::get('mensajes/enrutamiento/correlacion/{correlationId}', [MensajeEnrutamientoController::class, 'porCorrelacion']);
    Route::get('mensajes/enrutamiento/{messageId}', [MensajeEnrutamientoController::class, 'show']);
});

// Practica 2.5: orquestacion de servicios (endpoint de demostracion, sin auth)
Route::get('resumen-solicitud/{solicitudId}', [ResumenSolicitudController::class, 'show']);
