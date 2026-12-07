<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProcesamientoMensaje extends Model
{
    protected $table = 'procesamientos_mensaje';

    protected $fillable = [
        'message_id',
        'correlation_id',
        'pedido_id',
        'tipo_evento',
        'estado_procesamiento',
        'intentos',
        'fecha_publicacion',
        'fecha_inicio',
        'fecha_finalizacion',
        'error',
    ];

    protected $casts = [
        'fecha_publicacion' => 'datetime',
        'fecha_inicio' => 'datetime',
        'fecha_finalizacion' => 'datetime',
        'intentos' => 'integer',
    ];

    public const ESTADO_PENDIENTE = 'pendiente';
    public const ESTADO_PROCESANDO = 'procesando';
    public const ESTADO_COMPLETADO = 'completado';
    public const ESTADO_FALLIDO = 'fallido';
}
