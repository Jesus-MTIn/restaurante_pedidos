# Práctica 3.4 - Arquitecturas reactivas y de eventos

## Objetivo

Implementar un flujo reactivo en Estación Burger API donde, al guardar correctamente una solicitud, se emita un evento de dominio `SolicitudCreada` y dos consumidores independientes reaccionen al mismo evento:

- `RegistrarAuditoria`
- `NotificarResponsable`

Cada evento se rastrea mediante un identificador de correlación único (`correlation_id`, UUID).

## Arquitectura implementada

### Flujo

1. El cliente envía `POST /api/solicitudes` con un `asunto`.
2. `SolicitudController` valida los datos.
3. Se crea la entidad `Solicitud` dentro de una transacción de base de datos.
4. Una vez confirmada la transacción, se registra `SOLICITUD_PERSISTIDA` en el log estructurado.
5. Se dispara el evento de dominio `SolicitudCreada` (implementa `ShouldDispatchAfterCommit`).
6. Se registra `EVENTO_SOLICITUD_CREADA` en el log estructurado.
7. Los listeners `RegistrarAuditoria` y `NotificarResponsable` reaccionan al mismo evento de forma independiente.
8. Cada listener escribe su propio registro estructurado con el mismo `correlation_id`.

### Diagrama (Mermaid)

```mermaid
flowchart LR
    C[Cliente HTTP] -->|POST /api/solicitudes| CTRL[SolicitudController]
    CTRL -->|validar + UUID| TX[(DB Transaction)]
    TX -->|commit| S[(Tabla solicitudes)]
    S --> LOGP[Log: SOLICITUD_PERSISTIDA]
    LOGP --> EVT[Evento: SolicitudCreada\nShouldDispatchAfterCommit]
    EVT --> LOGE[Log: EVENTO_SOLICITUD_CREADA]
    EVT --> L1[Listener: RegistrarAuditoria]
    EVT --> L2[Listener: NotificarResponsable]
    L1 --> LOGA[Log: AUDITORIA_REGISTRADA]
    L2 --> LOGN[Log: NOTIFICACION_SIMULADA]
```

### Productor, evento y consumidores

| Rol | Componente | Responsabilidad |
|---|---|---|
| Productor | `App\Http\Controllers\Api\V1\SolicitudController` | Valida, persiste la solicitud, genera `correlation_id` y dispara el evento. |
| Evento de dominio | `App\Events\SolicitudCreada` | Transporta `solicitud_id`, `fecha`, `correlation_id`. Implementa `ShouldDispatchAfterCommit`. |
| Consumidor 1 | `App\Listeners\RegistrarAuditoria` | Comprueba existencia en BD y registra auditoría (`AUDITORIA_REGISTRADA`). |
| Consumidor 2 | `App\Listeners\NotificarResponsable` | Simula notificación al responsable y registra resultado (`NOTIFICACION_SIMULADA`). |

## Publish/Subscribe (pub/sub)

- **Publicador (publisher):** el controlador publica un hecho de dominio (`SolicitudCreada`) cuando la solicitud ya fue persistida.
- **Suscriptores (subscribers):** `RegistrarAuditoria` y `NotificarResponsable` se suscriben al evento y reaccionan de forma independiente.
- El productor no conoce la lógica interna de los consumidores; solo emite el evento.
- Los consumidores no se invocan entre sí ni dependen del resultado del otro.

## Diferencia entre listeners síncronos y ejecución mediante colas

- **Síncrono (implementado):** el listener se ejecuta en el mismo proceso de la petición HTTP. Es simple y determinista, pero acopla el tiempo de respuesta a la ejecución de los listeners y no aísla fallos.
- **Asíncrono con colas (opcional, no implementado):** el listener implementa `ShouldQueue` y se ejecuta en un worker aparte. Desacopla la latencia y permite reintentos, pero requiere infraestructura de colas, manejo de idempotencia y observabilidad adicional.

**Nota:** la independencia lógica de los listeners no implica aislamiento de fallos ni ejecución asíncrona. En esta práctica ambos son síncronos y se ejecutan en el mismo proceso.

## Garantía de publicación posterior a la persistencia

- La solicitud se crea dentro de `DB::transaction(...)`.
- El evento `SolicitudCreada` implementa `Illuminate\Contracts\Events\ShouldDispatchAfterCommit`.
- El controlador dispara el evento después de que la transacción retorna (persistencia confirmada).
- Con `ShouldDispatchAfterCommit`, si el evento se despacha dentro de una transacción abierta, Laravel lo difiere hasta el commit; si la transacción hace rollback, el evento no se despacha.
- Los logs `SOLICITUD_PERSISTIDA` y `EVENTO_SOLICITUD_CREADA` se escriben después del commit de la transacción, reflejando el orden real de ejecución.

## Archivos creados y modificados

### Creados
- `app/Events/SolicitudCreada.php`
- `app/Listeners/RegistrarAuditoria.php`
- `app/Listeners/NotificarResponsable.php`
- `app/Http/Controllers/Api/V1/SolicitudController.php`
- `app/Models/Solicitud.php`
- `database/migrations/2026_12_07_201853_create_solicitudes_table.php`
- `tests/Feature/SolicitudEventosTest.php`
- `postman/collections/practica-3.4-arquitectura-eventos.json`
- `scripts/verificar-practica-3.4.ps1`
- `docs/PRACTICA_3.4_ARQUITECTURA_EVENTOS.md`

### Modificados
- `routes/api.php` (rutas POST/GET de solicitudes)
- `config/logging.php` (canal `solicitudes_eventos`)
- `README.md` (sección de la práctica 3.4)

## Endpoints

### POST /api/solicitudes

Request:

```json
{
  "asunto": "Solicitud de revisión de pedido"
}
```

Response 201:

```json
{
  "success": true,
  "message": "Solicitud creada correctamente.",
  "data": {
    "solicitud_id": 1,
    "asunto": "Solicitud de revisión de pedido",
    "fecha": "2026-12-07T20:25:25+00:00",
    "correlation_id": "541c1c56-02f2-4fa4-9185-14acc576e1d3"
  },
  "errors": null
}
```

Response 422 (inválido):

```json
{
  "success": false,
  "message": "Los datos de la solicitud no son válidos.",
  "data": null,
  "errors": {
    "asunto": ["El asunto es obligatorio."]
  }
}
```

### GET /api/solicitudes/{id}

Retorna la solicitud persistida con `solicitud_id`, `asunto`, `fecha`, `correlation_id`.

## Autenticación

Los endpoints de solicitudes usan `auth.basic`, la misma política de autenticación existente en la API.

Credenciales de prueba (definidas por seeders, no publicar contraseñas reales):
- Usuario administrador: `admin@estacionburger.test`
- Contraseña: definida en la variable de entorno/seed local (ver `database/seeders/UserSeeder.php` en el entorno de desarrollo). Para el script de verificación usar `API_AUTH_USER` y `API_AUTH_PASSWORD`.

## Comandos de instalación y ejecución

```bash
# Instalar dependencias (si aplica)
composer install

# Ejecutar migración (sin borrar datos)
php artisan migrate

# Ver registro de eventos/listeners
php artisan event:list --event="App\Events\SolicitudCreada"

# Levantar servidor
php artisan serve

# Ejecutar pruebas de la práctica
php artisan test --filter=SolicitudEventosTest

# Ejecutar todas las pruebas
php artisan test
```

## Verificación con script (PowerShell)

```powershell
# Variables de entorno (no exponer contraseña en el comando)
$env:API_AUTH_USER = "admin@estacionburger.test"
$env:API_AUTH_PASSWORD = "<PASSWORD_LOCAL>"

# Ejecutar verificación
./scripts/verificar-practica-3.4.ps1 -BaseUrl "http://127.0.0.1:8000"
```

## Postman

- Colección: `postman/collections/practica-3.4-arquitectura-eventos.json`
- Variables: `base_url`, `auth_user`, `auth_password`, `solicitud_1_id`, `solicitud_2_id`, `correlation_1`, `correlation_2`.
- Requests incluidos:
  1. Crear solicitud 1 (Solicitud de revisión de pedido)
  2. Consultar solicitud 1
  3. Crear solicitud 2 (Solicitud de actualización de datos)
  4. Consultar solicitud 2
  5. Crear solicitud inválida (asunto vacío)
- Los scripts de test guardan automáticamente IDs y correlation IDs y validan códigos HTTP.

## Logs y trazabilidad

- Canal: `solicitudes_eventos`
- Archivo: `storage/logs/solicitudes-eventos.log`
- Marcadores:
  - `SOLICITUD_PERSISTIDA`
  - `EVENTO_SOLICITUD_CREADA`
  - `AUDITORIA_REGISTRADA`
  - `NOTIFICACION_SIMULADA`

Cada registro incluye `solicitud_id`, `correlation_id`, `fecha` e información de la operación.

### Comandos PowerShell para filtrar por correlation_id

```powershell
$cid = "<CORRELATION_ID>"
Select-String -Path storage/logs/solicitudes-eventos.log -Pattern $cid

# Solo marcadores clave para un correlation_id
Select-String -Path storage/logs/solicitudes-eventos.log -Pattern $cid | Select-String -Pattern "SOLICITUD_PERSISTIDA|EVENTO_SOLICITUD_CREADA|AUDITORIA_REGISTRADA|NOTIFICACION_SIMULADA"
```

## Pruebas realizadas

Pruebas automatizadas (`tests/Feature/SolicitudEventosTest.php`):
1. Creación válida devuelve 201 y persiste solicitud.
2. Emisión del evento `SolicitudCreada` con datos correctos.
3. Ejecución real de `RegistrarAuditoria` y `NotificarResponsable` con mismo `correlation_id`.
4. Dos solicitudes generan `correlation_id` distintos.
5. Solicitud inválida devuelve 422 y no emite eventos.
6. No se emiten eventos ni reacciones cuando una transacción se revierte.
7. El evento se publica solo después del commit.
8. No hay registros duplicados de listeners.
9. GET /api/solicitudes/{id} devuelve la solicitud persistida.

Resultado real de ejecución:
- `php artisan test --filter=SolicitudEventosTest`: **9 passed, 56 assertions**.
- `php artisan test` (suite completa): **98 passed, 1 skipped, 318 assertions**.

## Caso de fallo y rollback

Prueba: `test_no_se_emiten_eventos_ni_reacciones_si_la_transaccion_se_revierte`.

- Se abre una transacción, se crea una solicitud, se despacha `SolicitudCreada` y se lanza una excepción para forzar rollback.
- Resultado: la fila no existe en `solicitudes` y no aparecen registros `AUDITORIA_REGISTRADA` ni `NOTIFICACION_SIMULADA` en el log.
- Esto confirma que `ShouldDispatchAfterCommit` evita la publicación cuando la transacción no se confirma.

## Guía exacta de capturas para el informe PDF

1. **Estructura del proyecto:** captura de `app/Events`, `app/Listeners`, `app/Http/Controllers/Api/V1/SolicitudController.php` en el explorador.
2. **Registro de eventos:** salida de `php artisan event:list --event="App\Events\SolicitudCreada"` mostrando los 2 listeners.
3. **Migración ejecutada:** salida de `php artisan migrate` con `create_solicitudes_table ... DONE`.
4. **Postman - Crear solicitud 1:** request/response 201 con `solicitud_id` y `correlation_id`.
5. **Postman - Consultar solicitud 1:** GET mostrando los mismos datos.
6. **Postman - Crear solicitud 2:** response 201 con `correlation_id` distinto.
7. **Postman - Solicitud inválida:** response 422.
8. **Log estructurado:** fragmento de `storage/logs/solicitudes-eventos.log` filtrado por `correlation_id` mostrando `SOLICITUD_PERSISTIDA`, `EVENTO_SOLICITUD_CREADA`, `AUDITORIA_REGISTRADA`, `NOTIFICACION_SIMULADA`.
9. **Pruebas automatizadas:** salida de `php artisan test --filter=SolicitudEventosTest` en verde.
10. **Suite completa:** salida de `php artisan test` mostrando que no hay regresiones.
11. **Rollback (evidencia):** captura del test `test_no_se_emiten_eventos_ni_reacciones_si_la_transaccion_se_revierte` pasando (o fragmento del código + resultado).
12. **Script de verificación:** salida del `scripts/verificar-practica-3.4.ps1` con resumen PASS/FAIL.
