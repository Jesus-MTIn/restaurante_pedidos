# Diagrama de comunicación - Práctica 3.1

```mermaid
sequenceDiagram
    participant C as Cliente / Postman
    participant A as API Laravel
    participant P as Productor
    participant R as RabbitMQ
    participant Q as Cola pedidos.notificaciones
    participant K as Consumidor
    participant D as Base de datos

    C->>A: POST /api/v1/pedidos/{id}/notificacion-asincrona
    A->>P: Validar pedido y datos
    P->>P: Generar message_id y correlation_id
    P->>R: Publicar mensaje persistente
    R->>Q: Encolar mensaje
    P-->>A: Respuesta HTTP 202 (message_id, correlation_id)
    A-->>C: HTTP 202 Accepted

    Q->>K: Entregar mensaje
    K->>K: Validar estructura y correlation_id
    K->>D: Registrar inicio (procesando)
    K->>K: Simular notificación
    K->>D: Registrar finalización (completado)
    K->>R: ACK
```

## Notas

- La respuesta HTTP 202 se envía antes de que el consumidor procese el mensaje.
- El `correlation_id` se propaga desde la respuesta del productor hasta el registro final.
- El ACK se confirma únicamente después de completar el procesamiento.
- Los mensajes fallidos se envían a la DLQ `pedidos.notificaciones.dlq`.
```mermaid
flowchart LR
    C[Cliente] --> A[API Laravel]
    A --> P[Productor]
    P --> R[RabbitMQ]
    R --> Q[Cola pedidos.notificaciones]
    Q --> K[Consumidor]
    K --> D[(Base de datos)]
    R --> DLQ[DLQ pedidos.notificaciones.dlq]
```