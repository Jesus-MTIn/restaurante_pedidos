<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MensajeEnrutamiento extends Model
{
    protected $table = 'mensajes_enrutamiento';

    protected $fillable = [
        'message_id',
        'correlation_id',
        'tipo',
        'prioridad',
        'pedido_id',
        'datos',
        'estado',
        'destino',
        'routing_key',
        'filtro_resultado',
        'filtro_motivo',
        'consumidor',
        'resultado_procesamiento',
        'intentos',
        'fecha_publicacion',
        'fecha_procesamiento',
        'error',
    ];

    protected $casts = [
        'datos' => 'array',
        'pedido_id' => 'integer',
        'intentos' => 'integer',
        'fecha_publicacion' => 'datetime',
        'fecha_procesamiento' => 'datetime',
    ];

    public const ESTADO_RECIBIDO = 'recibido';
    public const ESTADO_VALIDADO = 'validado';
    public const ESTADO_FILTRADO = 'filtrado';
    public const ESTADO_ENRUTADO = 'enrutado';
    public const ESTADO_NO_ENRUTABLE = 'no_enrutable';
    public const ESTADO_PUBLICADO = 'publicado';
    public const ESTADO_EN_REVISION = 'en_revision';
    public const ESTADO_PROCESADO = 'procesado';
    public const ESTADO_FALLIDO = 'fallido';
}
