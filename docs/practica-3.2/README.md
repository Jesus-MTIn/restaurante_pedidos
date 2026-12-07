# Práctica 3.2 — Patrones de enrutamiento y distribución lógica

**Asignatura:** Integración e Implementación de Software  
**Proyecto:** Estación Burger (Laravel 13 + PHP 8.3 + RabbitMQ 3.13)  
**Rama:** `feature/practica-3.2-enrutamiento-filtrado`  
**Rama base:** `feature/practica-3.1-comunicacion-asincrona` (cambios de 3.1 conservados en el árbol de trabajo)

---

## 1. Estado de la práctica

| Elemento | Estado |
|---|---|
| Broker real | **Sí.** RabbitMQ 3.13 en Docker, exchange `pedidos.routing` tipo `direct`. |
| Consumidores simulados | **No.** Los consumidores son comandos Artisan reales que consumen colas reales. |
| Content-Based Router | Implementado y verificado con 3 destinos + `no_enrutables`. |
| Message Filter | Implementado y verificado con rechazo de regla de negocio. |
| Casos obligatorios 1–6 | Ejecutados contra RabbitMQ real; resultados en `casos-prueba.md`. |
| Pruebas automatizadas | 90 pruebas: 89 aprobadas, 1 omitida por defecto (integración real). |
| Prueba real de integración | Aprobada al ejecutarla con `RABBITMQ_INTEGRATION_TEST=true`. |

> La prueba de integración real se omite por defecto para que la suite no dependa de Docker. Al levantar RabbitMQ y definir la variable, se ejecuta y aprueba.

---

## 2. Proceso real seleccionado

Se reutiliza el **proceso de gestión de pedidos** de Estación Burger.

Eventos de dominio generados por el proceso real:

| Evento | Momento en que se genera | Productor |
|---|---|---|
| `pedido.creado` | Después de crear un pedido con `POST /api/v1/pedidos` (estado `pendiente`). | `PedidoController::storeDesdeContrato` → `EventoPedidoService::publicarCreado` |
| `pedido.confirmado` | Después de una transición válida a `confirmado` con `PATCH /api/v1/pedidos/{id}/estado`. | `PedidoController::actualizarEstado` → `EventoPedidoService::publicarConfirmado` |
| `pedido.cancelado` | Después de una transición válida a `cancelado` con `PATCH /api/v1/pedidos/{id}/estado`. | `PedidoController::actualizarEstado` → `EventoPedidoService::publicarCancelado` |

Se respetan las transiciones existentes del modelo `Pedido` (`Pedido::TRANSICIONES`). No se agregaron estados ni transiciones nuevas.

El evento `pedido.notificacion_solicitada` de la práctica 3.1 se conserva intacto y sigue usando su propio exchange/cola (`pedidos.eventos` / `pedidos.notificaciones`). La práctica 3.2 usa una topología separada para no duplicar publicaciones.

---

## 3. Situación problemática

La práctica 3.1 tenía un único consumidor de notificaciones. Todos los mensajes de pedidos llegaban a la misma cola, sin importar si el pedido era nuevo, confirmado o cancelado. Eso obligaba al consumidor a inspeccionar el contenido y decidir qué hacer, mezclando transporte con lógica de negocio.

La práctica 3.2 separa esas responsabilidades:

- Un **Message Filter** decide si el mensaje cumple las reglas de negocio.
- Un **Content-Based Router** decide a qué cola de negocio pertenece.
- RabbitMQ distribuye el mensaje a una única cola.
- Cada cola tiene su propio consumidor especializado.

---

## 4. Arquitectura antes y después

### Antes (3.1)

```text
POST /pedidos/{id}/notificacion-asincrona
        |
        v
NotificacionPedidoService
        |
        v
RabbitMQPublisher  ---> exchange pedidos.eventos (topic)
                              |
                              v
                     cola pedidos.notificaciones
                              |
                              v
              mensajes:consumir-notificaciones
                              |
                              v
                  ProcesadorNotificacionPedido
```

### Después (3.2)

```text
POST /pedidos  o  PATCH /pedidos/{id}/estado
        |
        v
EventoPedidoService  (arma contrato JSON)
        |
        v
ValidadorContratoMensaje  (validación estructural)
        |
        v
MessageFilter  (regla de negocio)
        |
        v
ContentBasedRouter  (selecciona destino + routing key)
        |
        v
RabbitMQRoutingPublisher  ---> exchange pedidos.routing (direct)
                                    |
              +---------------------+---------------------+
              |                     |                     |
              v                     v                     v
      pedidos.creados      pedidos.confirmados     pedidos.cancelados
              |                     |                     |
              v                     v                     v
  PedidoCreadoConsumer  PedidoConfirmadoConsumer  PedidoCanceladoConsumer
              |                     |                     |
              +---------------------+---------------------+
                                    |
                                    v
                     tabla mensajes_enrutamiento + logs

Tipo desconocido -> ContentBasedRouter -> pedidos.no_enrutables
                                      -> MensajeNoEnrutableConsumer
                                      -> estado en_revision
```

La topología de 3.1 no se elimina ni se purga. Las colas de 3.2 son nuevas y separadas.

---

## 5. Patrón Content-Based Router

Archivo: `app/Services/Mensajeria/ContentBasedRouter.php`

Responsabilidades:

- Inspeccionar `tipo` del mensaje.
- Seleccionar **un único** destino de negocio.
- Devolver destino, routing key y si el tipo es conocido.
- Derivar tipos desconocidos a `pedidos.no_enrutables`.

Reglas implementadas:

| Tipo | Destino | Routing key |
|---|---|---|
| `pedido.creado` | `pedidos.creados` | `pedido.creado` |
| `pedido.confirmado` | `pedidos.confirmados` | `pedido.confirmado` |
| `pedido.cancelado` | `pedidos.cancelados` | `pedido.cancelado` |
| Cualquier otro tipo estructuralmente válido | `pedidos.no_enrutables` | `pedido.no_enrutable` |

La selección del destino está separada de la publicación: el router no conoce `AMQPStreamConnection` ni `basic_publish`.

---

## 6. Patrón Message Filter

Archivo: `app/Services/Mensajeria/MessageFilter.php`

Se ejecuta **después** de la validación estructural y **antes** del router.

Regla de aceptación implementada: coherencia entre `tipo` y `datos.estado`.

| Tipo | Estado esperado en `datos.estado` |
|---|---|
| `pedido.creado` | `pendiente` |
| `pedido.confirmado` | `confirmado` |
| `pedido.cancelado` | `cancelado` |
| Tipo desconocido | Se permite pasar al router para dejarlo en revisión |

Si el estado no coincide:

- El mensaje **no** llega al router.
- El mensaje **no** se publica en ninguna cola de negocio.
- Se registra `estado = filtrado`, `filtro_resultado = rechazado` y `filtro_motivo`.
- Se conservan `message_id` y `correlation_id`.
- El endpoint HTTP responde **HTTP 409** con `success = false`.

Un rechazo del filtro no se confunde con un fallo de RabbitMQ: el filtro ocurre antes de la publicación y el transporte solo se intenta para mensajes aceptados.

---

## 7. Contrato de mensajes

Archivo de validación: `app/Services/Mensajeria/ValidadorContratoMensaje.php`  
Detalle completo: [`contrato-mensajes.md`](contrato-mensajes.md)

```json
{
  "id": "550e8400-e29b-41d4-a716-446655440000",
  "tipo": "pedido.confirmado",
  "prioridad": "alta",
  "correlation_id": "practica-32-caso-02",
  "datos": {
    "pedido_id": 7,
    "estado": "confirmado",
    "codigo": "PED-000007"
  }
}
```

Campos obligatorios: `id`, `tipo`, `prioridad`, `correlation_id`, `datos`, `datos.pedido_id`, `datos.estado`.  
`datos.codigo` es opcional.

El campo `tipo` **no** usa una regla `in`. Solo se valida formato (`^[a-z][a-z0-9_.-]*$`), para permitir demostrar el destino `no_enrutables`.

---

## 8. Productor y consumidores

### Productor real

`app/Services/Mensajeria/EventoPedidoService.php` construye el mensaje y llama a `EnrutadorMensajes`.

Se integra en:

- `PedidoController::storeDesdeContrato` → `pedido.creado`
- `PedidoController::actualizarEstado` → `pedido.confirmado` / `pedido.cancelado`

El `correlation_id` se toma del header `X-Correlation-Id` si está presente y tiene máximo 100 caracteres; si no, se genera uno con prefijo `practica-3.2-`.

### Consumidores reales

| Consumidor | Cola | Responsabilidad verificable |
|---|---|---|
| `PedidoCreadoConsumer` | `pedidos.creados` | Registra el nuevo pedido para preparación y deja constancia en `mensajes_enrutamiento`. |
| `PedidoConfirmadoConsumer` | `pedidos.confirmados` | Registra que el pedido quedó confirmado y disponible para preparación. |
| `PedidoCanceladoConsumer` | `pedidos.cancelados` | Registra la novedad de cancelación. |
| `MensajeNoEnrutableConsumer` | `pedidos.no_enrutables` | Deja el mensaje en `en_revision` para atención manual; no ejecuta lógica de negocio. |

Cada consumidor registra en logs y en base de datos: `message_id`, `correlation_id`, `tipo`, consumidor y resultado. Los consumidores de negocio son idempotentes: si el registro ya está `procesado`, no lo vuelven a procesar.

---

## 9. Configuración de RabbitMQ

Archivo: `config/rabbitmq.php`, sección `enrutamiento`.

| Elemento | Valor |
|---|---|
| Exchange | `pedidos.routing` |
| Tipo | `direct` |
| Durable | Sí |
| Cola nuevos | `pedidos.creados` |
| Cola confirmados | `pedidos.confirmados` |
| Cola cancelados | `pedidos.cancelados` |
| Cola revisión | `pedidos.no_enrutables` |
| DLX | `pedidos.routing.dlx` |
| DLQ | `pedidos.routing.dlq` |
| Reintentos máximos | 3 (`RABBITMQ_ROUTING_MAX_RETRIES`) |

Bindings:

```text
pedidos.routing -> pedidos.creados        (pedido.creado)
pedidos.routing -> pedidos.confirmados    (pedido.confirmado)
pedidos.routing -> pedidos.cancelados     (pedido.cancelado)
pedidos.routing -> pedidos.no_enrutables  (pedido.no_enrutable)
pedidos.routing.dlx -> pedidos.routing.dlq (fallido)
```

La topología se declara de forma idempotente en `RabbitMQTopology` tanto al publicar como al consumir.

---

## 10. Tratamiento de mensajes desconocidos

1. La validación estructural acepta el tipo si cumple el formato.
2. El Message Filter lo deja pasar con la regla `tipo_no_reconocido_se_permite_para_revision`.
3. El Content-Based Router lo envía a `pedidos.no_enrutables` con routing key `pedido.no_enrutable`.
4. Se registra `estado = no_enrutable` y `destino = pedidos.no_enrutables`.
5. El consumidor de revisión lo deja en `estado = en_revision`.
6. Ningún consumidor de negocio lo procesa.

No se descarta silenciosamente.

---

## 11. Tratamiento de mensajes filtrados

Ejemplo: `tipo = pedido.confirmado` con `datos.estado = cancelado`.

- Validación estructural: aceptada.
- Filtro: rechazado por `coherencia_tipo_estado`.
- Router: no se ejecuta.
- RabbitMQ: no se publica nada.
- Base de datos: `estado = filtrado`, `filtro_motivo` con la razón.
- HTTP: **409 Conflict** con `success = false`.
- Log: `mensaje.filtro_rechazado`.

---

## 12. Validación de mensajes

| Caso | Resultado |
|---|---|
| Campo obligatorio ausente | HTTP 422, `errors` con el campo. |
| Prioridad fuera de `alta/media/baja` | HTTP 422. |
| `id` no UUID | HTTP 422. |
| `datos.estado` no es un estado válido | HTTP 422. |
| `datos.pedido_id` inexistente | HTTP 422. |
| Tipo desconocido con formato válido | Aceptado y enviado a `no_enrutables`. |
| Tipo con caracteres inválidos | HTTP 422. |

La validación estructural no persiste el mensaje; por eso el caso 6 no crea registro en `mensajes_enrutamiento`.

---

## 13. Resultados reales de las pruebas

### Casos obligatorios

| Caso | Correlation ID | Resultado HTTP | Destino | Consumidor | Resultado |
|---|---|---|---|---|---|
| 1. `pedido.creado` (proceso real) | `practica-32-caso-01-real` | 201 al crear pedido; evento publicado | `pedidos.creados` | `PedidoCreadoConsumer` | `procesado` |
| 2. `pedido.confirmado` (proceso real) | `practica-32-caso-02-real` | 200 al confirmar; evento publicado | `pedidos.confirmados` | `PedidoConfirmadoConsumer` | `procesado` |
| 3. `pedido.cancelado` (proceso real) | `practica-32-caso-03-real` | 200 al cancelar; evento publicado | `pedidos.cancelados` | `PedidoCanceladoConsumer` | `procesado` |
| 4. Tipo desconocido | `practica-32-caso-04` | 202 | `pedidos.no_enrutables` | `MensajeNoEnrutableConsumer` | `en_revision` |
| 5. Filtro rechaza | `practica-32-caso-05` | 409 | Ninguno | Ninguno | `filtrado` |
| 6. Sin `prioridad` | `practica-32-caso-06` | 422 | Ninguno | Ninguno | Sin registro |

Mensajes reales observados:

- Caso 1: `c45170c8-be21-45e1-8054-29584ee24dae` (pedido 7, `PED-000007`).
- Caso 2: `730ff873-08e0-4f8b-bbc3-476287bd9e9b` (pedido 7).
- Caso 3: `fbc3f3a4-3931-4470-9de9-4e00fcee40b4` (pedido 8, `PED-000008`).
- Caso 4: `5ab9c713-47da-4688-8186-94803e1eb6c5`.
- Caso 5: `83aa3d5a-0ddb-422e-b16a-b60130fa6053`.
- Caso 6: `c1360f17-c529-4571-b7e2-5c06fc6deec3` (rechazado antes de persistir).

Detalle completo con JSON y resultados observados en [`casos-prueba.md`](casos-prueba.md).

### Pruebas automatizadas

```powershell
php artisan test
```

Resultado real:

```text
Tests:    90
Passed:   89
Skipped:  1   (RabbitMQEnrutamientoIntegracionTest, por defecto)
Assertions: 262
```

Prueba real con broker:

```powershell
$env:RABBITMQ_INTEGRATION_TEST="true"
php artisan test --filter=RabbitMQEnrutamientoIntegracionTest
Remove-Item Env:RABBITMQ_INTEGRATION_TEST
```

Resultado real:

```text
Tests: 1
Passed: 1
Assertions: 5
```

---

## 14. Limitaciones encontradas

1. **Docker Desktop no estaba iniciado al comienzo.** Se inició manualmente y luego `docker compose up -d` levantó RabbitMQ. Si Docker no está disponible, la suite normal sigue funcionando porque usa `NullPublicadorEnrutado` en pruebas y la prueba real se omite.
2. **Consumidores de evidencia con `--once`.** Para las capturas se usó `--once`, que procesa un mensaje y termina. El modo continuo también está implementado y documentado.
3. **DLQ no forzada en la demostración manual.** El código limita reintentos a 3 y rechaza sin requeue al superarlos, pero no se provocó un fallo artificial para no alterar datos. Se recomienda una prueba controlada en un entorno de laboratorio.
4. **La prueba de integración real no corre por defecto.** Requiere RabbitMQ levantado y `RABBITMQ_INTEGRATION_TEST=true`.
5. **No se modificó el frontend.** La práctica es de backend/integración.
6. **No se hicieron commits.** El usuario lo prohibió expresamente. Los cambios están en el árbol de trabajo de la rama `feature/practica-3.2-enrutamiento-filtrado`.

---

## 15. Diferencia entre enrutar y filtrar

| Aspecto | Message Filter | Content-Based Router |
|---|---|---|
| Pregunta que responde | ¿El mensaje cumple la regla de negocio? | ¿A qué destino pertenece? |
| Entrada | Mensaje ya validado estructuralmente. | Mensaje aceptado por el filtro. |
| Salida | Aceptado / rechazado + motivo. | Destino + routing key. |
| Efecto si falla | No se publica; se registra el rechazo. | No aplica: todo tipo tiene destino, incluido `no_enrutables`. |
| Dónde se registra | `estado = filtrado`, `filtro_motivo`. | `destino`, `routing_key`, `estado = publicado/no_enrutable`. |
| Quién lo implementa | `MessageFilter` | `ContentBasedRouter` |

Filtrar es **decidir si el mensaje debe continuar**. Enrutar es **decidir a dónde debe ir**. En esta práctica el filtro se ejecuta antes del router.

---

## 16. Broker real o consumidores simulados

Se utilizó **RabbitMQ real**:

- Contenedor `estacionburger-rabbitmq` (imagen `rabbitmq:3.13-management`).
- Exchange `pedidos.routing` tipo `direct`.
- Colas reales y consumidores Artisan reales.
- ACK observado en logs (`consumidor.ack_enviado`).
- Verificación con `rabbitmqctl list_queues`, `list_exchanges` y `list_bindings`.

No se usaron consumidores simulados para la entrega. La única simulación es el publicador nulo usado **exclusivamente en la suite automatizada** para no depender de Docker; las pruebas que verifican publicación usan mocks y la prueba de integración real usa el publicador RabbitMQ real.

---

## 17. Archivos implementados

### Nuevos

```text
app/Contracts/PublicadorEnrutado.php
app/Exceptions/TransporteMensajeException.php
app/Models/MensajeEnrutamiento.php
app/Services/Mensajeria/ValidadorContratoMensaje.php
app/Services/Mensajeria/MessageFilter.php
app/Services/Mensajeria/ContentBasedRouter.php
app/Services/Mensajeria/EnrutadorMensajes.php
app/Services/Mensajeria/EventoPedidoService.php
app/Services/Mensajeria/RabbitMQTopology.php
app/Services/Mensajeria/RabbitMQRoutingPublisher.php
app/Services/Mensajeria/NullPublicadorEnrutado.php
app/Services/Mensajeria/Consumidores/PedidoCreadoConsumer.php
app/Services/Mensajeria/Consumidores/PedidoConfirmadoConsumer.php
app/Services/Mensajeria/Consumidores/PedidoCanceladoConsumer.php
app/Services/Mensajeria/Consumidores/MensajeNoEnrutableConsumer.php
app/Console/Commands/ConsumirColaEnrutamiento.php
app/Console/Commands/MensajesConsumirPedidosCreados.php
app/Console/Commands/MensajesConsumirPedidosConfirmados.php
app/Console/Commands/MensajesConsumirPedidosCancelados.php
app/Console/Commands/MensajesConsumirNoEnrutables.php
app/Http/Controllers/Api/V1/MensajeEnrutamientoController.php
database/migrations/2026_11_25_120000_create_mensajes_enrutamiento_table.php
tests/Unit/ContentBasedRouterTest.php
tests/Unit/MessageFilterTest.php
tests/Unit/ValidadorContratoMensajeTest.php
tests/Feature/EnrutamientoApiTest.php
tests/Feature/EventosPedidoIntegracionTest.php
tests/Feature/ConsumidoresEnrutamientoTest.php
tests/Feature/RabbitMQEnrutamientoIntegracionTest.php
```

### Modificados

```text
config/rabbitmq.php
.env.example
routes/api.php
app/Providers/AppServiceProvider.php
app/Http/Controllers/Api/V1/PedidoController.php
```

No se eliminaron archivos ni funcionalidades de 3.1.

---

## 18. Comandos rápidos

```powershell
# RabbitMQ
docker compose up -d
docker ps

# Backend
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8000

# Consumidores (modo continuo, una terminal por consumidor)
php artisan mensajes:consumir-pedidos-creados
php artisan mensajes:consumir-pedidos-confirmados
php artisan mensajes:consumir-pedidos-cancelados
php artisan mensajes:consumir-no-enrutables

# Consumidores (un solo mensaje, para evidencias)
php artisan mensajes:consumir-pedidos-creados --once
php artisan mensajes:consumir-pedidos-confirmados --once
php artisan mensajes:consumir-pedidos-cancelados --once
php artisan mensajes:consumir-no-enrutables --once

# Logs en tiempo real (PowerShell)
Get-Content storage/logs/laravel.log -Wait -Tail 50

# Pruebas
php artisan test
```

Panel de RabbitMQ: <http://127.0.0.1:15672>

Credenciales: se leen de `.env` (`RABBITMQ_USER`, `RABBITMQ_PASSWORD`). No se documentan valores.

---

## 19. Documentos de la práctica

- [`contrato-mensajes.md`](contrato-mensajes.md)
- [`reglas-enrutamiento.md`](reglas-enrutamiento.md)
- [`flujo-mensajes.mmd`](flujo-mensajes.mmd)
- [`casos-prueba.md`](casos-prueba.md)
- [`guia-evidencias.md`](guia-evidencias.md)
- [`matriz-cumplimiento.md`](matriz-cumplimiento.md)
- [`Practica_3_2_Enrutamiento_Filtrado.postman_collection.json`](Practica_3_2_Enrutamiento_Filtrado.postman_collection.json)
