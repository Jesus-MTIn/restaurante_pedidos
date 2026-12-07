<?php

namespace App\Listeners;

use App\Events\SolicitudCreada;
use Illuminate\Support\Facades\Log;

class NotificarResponsable
{
    /**
     * Handle the event.
     */
    public function handle(SolicitudCreada $event): void
    {
        $contexto = [
            'identificador' => 'NOTIFICACION_SIMULADA',
            'solicitud_id' => $event->solicitudId,
            'correlation_id' => $event->correlationId,
            'fecha' => $event->fecha,
            'destinatario' => 'responsable@estacionburger.test',
            'canal' => 'simulado',
            'resultado' => 'notificacion simulada registrada',
        ];

        Log::channel('solicitudes_eventos')->info('NOTIFICACION_SIMULADA', $contexto);
    }
}
