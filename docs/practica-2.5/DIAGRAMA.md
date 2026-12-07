# Diagrama de secuencia - Practica 2.5

```mermaid
sequenceDiagram
    autonumber
    participant C as Cliente / Postman
    participant O as Orquestador Laravel
    participant U as Servicio Usuarios
    participant E as Servicio Estados

    C->>O: GET /api/resumen-solicitud/101 (X-Correlation-ID opcional)
    O->>O: Validar/generar Correlation ID

    O->>U: GET /usuarios/7 (X-Correlation-ID)
    U-->>O: 200 {id:7, nombre:"Ana"}

    O->>E: GET /estados/101 (X-Correlation-ID)
    E-->>O: 200 {solicitud_id:101, estado:"pendiente"}

    O->>O: Validar campos y componer JSON unificado
    O-->>C: 200 {solicitud_id, usuario, estado, correlation_id}

    Note over C,O: Flujo alternativo (servicio falla)
    C->>O: GET /api/resumen-solicitud/101
    O->>U: GET /usuarios/7
    U-->>O: 500 / timeout / conexion fallida
    O->>O: Registrar error (servicio, tipo, codigo HTTP, correlation ID, fecha)
    O-->>C: 502 {mensaje, correlation_id}
```
