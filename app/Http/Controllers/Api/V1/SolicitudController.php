<?php

namespace App\Http\Controllers\Api\V1;

use App\Events\SolicitudCreada;
use App\Http\Controllers\Controller;
use App\Models\Solicitud;
use App\Traits\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class SolicitudController extends Controller
{
    use ApiResponse;

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'asunto' => ['required', 'string', 'max:255', 'regex:/\S/'],
        ], [
            'asunto.required' => 'El asunto es obligatorio.',
            'asunto.string' => 'El asunto debe ser una cadena de texto.',
            'asunto.max' => 'El asunto no debe superar los 255 caracteres.',
            'asunto.regex' => 'El asunto no puede estar vacío.',
        ]);

        if ($validator->fails()) {
            return $this->errorResponse(
                'Los datos de la solicitud no son válidos.',
                $validator->errors()->toArray(),
                422
            );
        }

        $asunto = $validator->validated()['asunto'];
        $correlationId = (string) Str::uuid();

        $solicitud = DB::transaction(function () use ($asunto, $correlationId): Solicitud {
            return Solicitud::create([
                'asunto' => $asunto,
                'correlation_id' => $correlationId,
            ]);
        });

        $fecha = $solicitud->created_at?->toIso8601String() ?? now()->toIso8601String();

        Log::channel('solicitudes_eventos')->info('SOLICITUD_PERSISTIDA', [
            'identificador' => 'SOLICITUD_PERSISTIDA',
            'solicitud_id' => $solicitud->id,
            'correlation_id' => $solicitud->correlation_id,
            'fecha' => $fecha,
            'asunto' => $solicitud->asunto,
        ]);

        event(new SolicitudCreada(
            solicitudId: $solicitud->id,
            fecha: $fecha,
            correlationId: $solicitud->correlation_id,
        ));

        Log::channel('solicitudes_eventos')->info('EVENTO_SOLICITUD_CREADA', [
            'identificador' => 'EVENTO_SOLICITUD_CREADA',
            'solicitud_id' => $solicitud->id,
            'correlation_id' => $solicitud->correlation_id,
            'fecha' => $fecha,
        ]);

        return $this->successResponse([
            'solicitud_id' => $solicitud->id,
            'asunto' => $solicitud->asunto,
            'fecha' => $fecha,
            'correlation_id' => $solicitud->correlation_id,
        ], 'Solicitud creada correctamente.', 201);
    }

    public function show(int $id): JsonResponse
    {
        $solicitud = Solicitud::find($id);

        if (! $solicitud) {
            return $this->errorResponse('La solicitud solicitada no existe.', null, 404);
        }

        $fecha = $solicitud->created_at?->toIso8601String();

        return $this->successResponse([
            'solicitud_id' => $solicitud->id,
            'asunto' => $solicitud->asunto,
            'fecha' => $fecha,
            'correlation_id' => $solicitud->correlation_id,
        ], 'Solicitud consultada correctamente.');
    }
}
