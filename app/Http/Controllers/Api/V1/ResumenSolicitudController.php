<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\ResumenSolicitudService;
use App\Exceptions\ServicioExternoException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ResumenSolicitudController extends Controller
{
    public function __construct(private ResumenSolicitudService $servicio)
    {
    }

    public function show(Request $request, int $solicitudId): JsonResponse
    {
        $correlationId = $this->resolverCorrelationId($request);

        try {
            $data = $this->servicio->obtener($solicitudId, $correlationId);
        } catch (ServicioExternoException $e) {
            return response()->json([
                'mensaje' => 'No fue posible obtener el resumen de la solicitud.',
                'correlation_id' => $correlationId,
            ], 502)->header('X-Correlation-ID', $correlationId);
        }

        return response()->json($data, 200)->header('X-Correlation-ID', $correlationId);
    }

    private function resolverCorrelationId(Request $request): string
    {
        $recibido = $request->header('X-Correlation-ID');

        if (is_string($recibido) && $recibido !== '' && preg_match('/^[A-Za-z0-9\-_\.]{1,128}$/', $recibido)) {
            return $recibido;
        }

        return (string) Str::uuid();
    }
}
