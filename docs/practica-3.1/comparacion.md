# Comparación síncrona vs asíncrona - Práctica 3.1

| Aspecto | Síncrona (`/notificacion-sincrona`) | Asíncrona (`/notificacion-asincrona`) |
|---|---|---|
| Respuesta HTTP | 200 cuando termina el procesamiento | 202 al publicar el mensaje |
| Dependencia del consumidor | El procesamiento ocurre en el mismo request | El consumidor puede estar detenido; el mensaje queda en cola |
| Tiempo de respuesta inicial | Incluye tiempo de procesamiento | Solo tiempo de publicación |
| Trazabilidad | correlation_id en respuesta y BD | correlation_id en respuesta, mensaje, logs y BD |
| Reintentos | No aplica (fallo inmediato) | Reintentos limitados + DLQ |

## Medición real obtenida

- Notificación síncrona: `duracion_ms = 27` en una ejecución local (NOTIFICACION_DELAY_MS=0).
- Notificación asíncrona: la API responde tras publicar en RabbitMQ; el procesamiento ocurre después en el consumidor.

No se inventan mediciones adicionales. Si se desea visualizar la diferencia, configurar `NOTIFICACION_DELAY_MS` con un valor mayor (por ejemplo 2000) en pruebas de demostración.
```