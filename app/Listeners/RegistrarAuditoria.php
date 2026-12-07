<?php

namespace App\Listeners;

use App\Events\SolicitudCreada;
use App\Models\Solicitud;
use Illuminate\Support\Facades\Log;

class RegistrarAuditoria
{
    /**
     * Handle the event.
     */
    public function handle(SolicitudCreada $event): void
    {
        $existe = Solicitud::query()->whereKey($event->solicitudId)->exists();

        $contexto = [
            'identificador' => 'AUDITORIA_REGISTRADA',
            'solicitud_id' => $event->solicitudId,
            'correlation_id' => $event->correlationId,
            'fecha' => $event->fecha,
            'solicitud_existe' => $existe,
        ];

        Log::channel('solicitudes_eventos')->info('AUDITORIA_REGISTRADA', $contexto);
    }
}
