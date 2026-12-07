<?php

namespace App\Services;

use App\Exceptions\ServicioExternoException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ResumenSolicitudService
{
    public function __construct(private int $timeout = 3)
    {
    }

    /**
     * Orquesta las consultas HTTP a los servicios de usuarios y estados.
     *
     * @return array{solicitud_id:int,usuario:array{id:int,nombre:string},estado:string,correlation_id:string}
     *
     * @throws ServicioExternoException
     */
    public function obtener(int $solicitudId, string $correlationId): array
    {
        // Relacion simulada y documentada para la practica: solicitud 101 -> usuario 7.
        $usuarioId = $solicitudId === 101 ? 7 : 7;

        $usuariosUrl = rtrim((string) config('services.usuarios.url'), '/') . '/usuarios/' . $usuarioId;
        $estadosUrl = rtrim((string) config('services.estados.url'), '/') . '/estados/' . $solicitudId;

        $headers = ['X-Correlation-ID' => $correlationId];

        // --- Servicio de usuarios ---
        try {
            $respuestaUsuarios = Http::timeout($this->timeout)
                ->withHeaders($headers)
                ->get($usuariosUrl);
        } catch (\Throwable $e) {
            $this->registrarError('usuarios', 'conexion', null, $correlationId, $e->getMessage());
            throw new ServicioExternoException('usuarios', 'conexion', null, $correlationId);
        }

        if (! $respuestaUsuarios->successful()) {
            $this->registrarError('usuarios', 'http', $respuestaUsuarios->status(), $correlationId);
            throw new ServicioExternoException('usuarios', 'http', $respuestaUsuarios->status(), $correlationId);
        }

        $usuario = $respuestaUsuarios->json();
        if (! is_array($usuario) || ! isset($usuario['id'], $usuario['nombre'])) {
            $this->registrarError('usuarios', 'estructura', $respuestaUsuarios->status(), $correlationId);
            throw new ServicioExternoException('usuarios', 'estructura', $respuestaUsuarios->status(), $correlationId);
        }

        // --- Servicio de estados ---
        try {
            $respuestaEstados = Http::timeout($this->timeout)
                ->withHeaders($headers)
                ->get($estadosUrl);
        } catch (\Throwable $e) {
            $this->registrarError('estados', 'conexion', null, $correlationId, $e->getMessage());
            throw new ServicioExternoException('estados', 'conexion', null, $correlationId);
        }

        if (! $respuestaEstados->successful()) {
            $this->registrarError('estados', 'http', $respuestaEstados->status(), $correlationId);
            throw new ServicioExternoException('estados', 'http', $respuestaEstados->status(), $correlationId);
        }

        $estado = $respuestaEstados->json();
        if (! is_array($estado) || ! isset($estado['solicitud_id'], $estado['estado'])) {
            $this->registrarError('estados', 'estructura', $respuestaEstados->status(), $correlationId);
            throw new ServicioExternoException('estados', 'estructura', $respuestaEstados->status(), $correlationId);
        }

        return [
            'solicitud_id' => $solicitudId,
            'usuario' => [
                'id' => $usuario['id'],
                'nombre' => $usuario['nombre'],
            ],
            'estado' => $estado['estado'],
            'correlation_id' => $correlationId,
        ];
    }

    private function registrarError(string $servicio, string $tipo, ?int $codigoHttp, string $correlationId, ?string $detalle = null): void
    {
        Log::error('Fallo al consultar servicio externo', [
            'servicio' => $servicio,
            'tipo' => $tipo,
            'codigo_http' => $codigoHttp,
            'correlation_id' => $correlationId,
            'detalle' => $detalle,
            'fecha' => now()->toIso8601String(),
        ]);
    }
}
