# Matriz de cumplimiento — Práctica 3.2

**Práctica:** Patrones de enrutamiento y distribución lógica  
**Proyecto:** Estación Burger (Laravel 13 + PHP 8.3 + RabbitMQ 3.13)  
**Rama:** `feature/practica-3.2-enrutamiento-filtrado`  
**Base:** `feature/practica-3.1-comunicacion-asincrona`  
**Broker:** RabbitMQ real en Docker (`estacionburger-rabbitmq`)  
**Fecha de verificación:** 2026-11-25

---

## 1. Resumen de criterios

| # | Criterio de evaluación | Estado | Evidencia principal |
|---:|---|---|---|
| 1 | Content-Based Router implementado y diferenciado del filtro | **Cumplido** | `ContentBasedRouter.php`, `reglas-enrutamiento.md`, casos 1–4 |
| 2 | Message Filter implementado antes del router y con rechazo efectivo | **Cumplido** | `MessageFilter.php`, `EnrutadorMensajes.php`, caso 5 |
| 3 | Integración con el proceso real y broker real | **Cumplido** | `EventoPedidoService.php`, `PedidoController.php`, consumidores Artisan, RabbitMQ real |
| 4 | Pruebas, evidencias y documentación | **Cumplido** | 90 pruebas, 6 casos ejecutados, 25 capturas guiadas, documentos y colección Postman |

**Resultado global: 4 de 4 criterios cumplidos.**

---

## 2. Criterio 1 — Content-Based Router

| Requisito | Implementación | Evidencia | Estado |
|---|---|---|---|
| Inspecciona el contenido del mensaje | `ContentBasedRouter::resolver(string $tipo)` usa el campo `tipo` | `app/Services/Mensajeria/ContentBasedRouter.php` | Cumplido |
| Selecciona un único destino | Devuelve un solo `destino` y una sola `routing_key` | Pruebas unitarias `ContentBasedRouterTest` | Cumplido |
| `pedido.creado` → cola de creados | Mapa `REGLAS['pedido.creado'] = pedidos.creados` | Caso 1; `pedidos.creados` recibió el mensaje | Cumplido |
| `pedido.confirmado` → cola de confirmados | Mapa `REGLAS['pedido.confirmado'] = pedidos.confirmados` | Caso 2; `pedidos.confirmados` recibió el mensaje | Cumplido |
| `pedido.cancelado` → cola de cancelados | Mapa `REGLAS['pedido.cancelado'] = pedidos.cancelados` | Caso 3; `pedidos.cancelados` recibió el mensaje | Cumplido |
| Tipo desconocido → `no_enrutables` | Fallback explícito a `pedidos.no_enrutables` / `pedido.no_enrutable` | Caso 4; `MensajeNoEnrutableConsumer` procesó el mensaje | Cumplido |
| Router separado del transporte | El router no conoce `AMQPStreamConnection` ni `basic_publish` | `EnrutadorMensajes` orquesta; `RabbitMQRoutingPublisher` publica | Cumplido |
| Routing key correcta por destino | Configurada en `config/rabbitmq.php` → `enrutamiento.destinos` | Bindings verificados con `rabbitmqctl list_bindings` | Cumplido |
| Un solo consumidor por cola | Cuatro comandos Artisan independientes, uno por cola | `app/Console/Commands/MensajesConsumir*.php` | Cumplido |

**Conclusión:** el enrutamiento depende del contenido (`tipo`) y no de la cola de origen. Cada mensaje aceptado llega a exactamente una cola de negocio (o a revisión).

---

## 3. Criterio 2 — Message Filter

| Requisito | Implementación | Evidencia | Estado |
|---|---|---|---|
| Se ejecuta después de la validación estructural | Orden en `EnrutadorMensajes::enrutar`: validar → filtrar → enrutar → publicar | `app/Services/Mensajeria/EnrutadorMensajes.php` | Cumplido |
| Se ejecuta antes del router | Si el filtro rechaza, `ContentBasedRouter` no se invoca | Caso 5: `destino = null`, `routing_key = null` | Cumplido |
| Regla de negocio explícita | Coherencia `tipo` ↔ `datos.estado` | `MessageFilter::ESTADOS_ESPERADOS` | Cumplido |
| `pedido.creado` exige `pendiente` | Regla `coherencia_tipo_estado` | `MessageFilterTest` | Cumplido |
| `pedido.confirmado` exige `confirmado` | Regla `coherencia_tipo_estado` | `MessageFilterTest` | Cumplido |
| `pedido.cancelado` exige `cancelado` | Regla `coherencia_tipo_estado` | `MessageFilterTest` | Cumplido |
| Tipo desconocido no se bloquea | Regla `tipo_no_reconocido_se_permite_para_revision` | Caso 4; llega a `pedidos.no_enrutables` | Cumplido |
| Rechazo no publica en ninguna cola | El publicador solo se llama tras aceptación | Caso 5; colas en `0` mensajes | Cumplido |
| Rechazo registra motivo | `estado = filtrado`, `filtro_resultado = rechazado`, `filtro_motivo` | Registro del caso 5 en `mensajes_enrutamiento` | Cumplido |
| Rechazo conserva trazabilidad | Se conservan `message_id` y `correlation_id` | Respuesta HTTP 409 y consulta por correlación | Cumplido |
| Rechazo responde con error controlado | HTTP 409, `success = false` | `MensajeEnrutamientoController::store` | Cumplido |
| Rechazo se distingue de fallo de transporte | Filtro antes del transporte; transporte responde 503 | Códigos 409 vs. 503 | Cumplido |

**Conclusión:** el filtro decide si el mensaje debe continuar; el router decide a dónde va. Un mensaje filtrado nunca llega al router ni a RabbitMQ.

---

## 4. Criterio 3 — Integración con el proceso real y broker real

| Requisito | Implementación | Evidencia | Estado |
|---|---|---|---|
| Reutiliza el proceso de pedidos existente | `PedidoController` publica eventos en crear y cambiar estado | `app/Http/Controllers/Api/V1/PedidoController.php` | Cumplido |
| Evento al crear pedido | `EventoPedidoService::publicarCreado` tras `POST /api/v1/pedidos` | Caso real 1; pedido 7 / `PED-000007` | Cumplido |
| Evento al confirmar pedido | `publicarConfirmado` tras `PATCH /api/v1/pedidos/{id}/estado` | Caso real 2; pedido 7 | Cumplido |
| Evento al cancelar pedido | `publicarCancelado` tras `PATCH` con `cancelado` | Caso real 3; pedido 8 / `PED-000008` | Cumplido |
| No se alteran reglas de negocio ni transiciones | Se usa `Pedido::TRANSICIONES` sin cambios | Modelo `Pedido` intacto | Cumplido |
| Broker real, no simulado | RabbitMQ 3.13 en Docker, exchange `pedidos.routing` tipo `direct` | `docker ps`, `rabbitmqctl list_exchanges` | Cumplido |
| Topología declarada de forma idempotente | `RabbitMQTopology` declara exchange, colas, bindings y DLX | Publicación y consumo repetidos sin errores | Cumplido |
| Consumidores reales | Comandos Artisan que consumen colas reales | Logs `consumidor.mensaje_recibido` y `consumidor.ack_enviado` | Cumplido |
| ACK tras procesamiento | `basic_ack` al completar; sin ACK doble | Logs de los cuatro consumidores | Cumplido |
| Errores controlados y sin reintentos infinitos | Máximo 3 intentos; luego `basic_nack` sin requeue hacia DLQ | `RABBITMQ_ROUTING_MAX_RETRIES`, configuración DLX/DLQ | Cumplido (código) |
| Idempotencia | Si el registro ya está `procesado`, no se reprocesa | `ConsumidoresEnrutamientoTest` | Cumplido |
| Conserva la funcionalidad 3.1 | Exchange/cola de notificaciones sin cambios | `pedidos.eventos` / `pedidos.notificaciones` intactos | Cumplido |
| Correlation ID de extremo a extremo | Se toma de `X-Correlation-Id` o se genera | Respuestas y consultas de trazabilidad | Cumplido |

**Conclusión:** el patrón está integrado en el flujo real de pedidos y verificado contra un broker real. No se usaron consumidores simulados para la entrega.

---

## 5. Criterio 4 — Pruebas, evidencias y documentación

| Requisito | Implementación | Evidencia | Estado |
|---|---|---|---|
| Caso 1: primer tipo válido | `pedido.creado` → `pedidos.creados` | HTTP 202; `procesado`; ACK | Cumplido |
| Caso 2: segundo tipo válido | `pedido.confirmado` → `pedidos.confirmados` | HTTP 202; `procesado`; ACK | Cumplido |
| Caso 3: tercer tipo válido | `pedido.cancelado` → `pedidos.cancelados` | HTTP 202; `procesado`; ACK | Cumplido |
| Caso 4: tipo desconocido | `pedido.desconocido` → `pedidos.no_enrutables` | HTTP 202; `en_revision` | Cumplido |
| Caso 5: filtro rechaza | `pedido.confirmado` + estado `cancelado` | HTTP 409; `filtrado`; sin publicación | Cumplido |
| Caso 6: falta campo obligatorio | Sin `prioridad` | HTTP 422; sin registro; sin publicación | Cumplido |
| Casos con correlation IDs distintos | `practica-32-caso-01` … `practica-32-caso-06` | `casos-prueba.md` | Cumplido |
| Pruebas unitarias | Validador, filtro y router | `tests/Unit/*` | Cumplido |
| Pruebas de feature/API | Seis casos, duplicados, errores y trazabilidad | `tests/Feature/EnrutamientoApiTest.php` | Cumplido |
| Pruebas de consumidores | Procesamiento, ACK e idempotencia | `tests/Feature/ConsumidoresEnrutamientoTest.php` | Cumplido |
| Prueba de integración real | RabbitMQ real, activada por variable de entorno | `RabbitMQEnrutamientoIntegracionTest` | Cumplido |
| Suite completa ejecutada | 90 pruebas, 89 aprobadas, 1 omitida, 262 aserciones | `php artisan test` | Cumplido |
| Evidencias guiadas | 25 capturas con comandos y resultados esperados | `guia-evidencias.md` | Cumplido |
| Diagrama de flujo | Mermaid del recorrido del mensaje | `flujo-mensajes.mmd` | Cumplido |
| Contrato documentado | Campos, tipos y validaciones | `contrato-mensajes.md` | Cumplido |
| Reglas documentadas | Tabla definitiva de filtrado y enrutamiento | `reglas-enrutamiento.md` | Cumplido |
| Colección Postman | Casos, trazabilidad y flujo real | `Practica_3_2_Enrutamiento_Filtrado.postman_collection.json` | Cumplido |

**Conclusión:** los seis casos obligatorios se ejecutaron y quedaron documentados con resultados reales. La suite automatizada y la prueba de integración real respaldan el comportamiento.

---

## 6. Trazabilidad requisito → archivo → prueba

| Requisito | Archivo principal | Prueba asociada |
|---|---|---|
| Validación del contrato | `app/Services/Mensajeria/ValidadorContratoMensaje.php` | `tests/Unit/ValidadorContratoMensajeTest.php` |
| Filtrado de negocio | `app/Services/Mensajeria/MessageFilter.php` | `tests/Unit/MessageFilterTest.php` |
| Selección de destino | `app/Services/Mensajeria/ContentBasedRouter.php` | `tests/Unit/ContentBasedRouterTest.php` |
| Orquestación | `app/Services/Mensajeria/EnrutadorMensajes.php` | `tests/Feature/EnrutamientoApiTest.php` |
| Publicación RabbitMQ | `app/Services/Mensajeria/RabbitMQRoutingPublisher.php` | `tests/Feature/RabbitMQEnrutamientoIntegracionTest.php` |
| Topología | `app/Services/Mensajeria/RabbitMQTopology.php` | Integración real + verificación `rabbitmqctl` |
| Consumidores | `app/Services/Mensajeria/Consumidores/*` | `tests/Feature/ConsumidoresEnrutamientoTest.php` |
| Integración con pedidos | `app/Http/Controllers/Api/V1/PedidoController.php` | `tests/Feature/EventosPedidoIntegracionTest.php` |
| Endpoint de diagnóstico | `app/Http/Controllers/Api/V1/MensajeEnrutamientoController.php` | `tests/Feature/EnrutamientoApiTest.php` |
| Persistencia y trazabilidad | `app/Models/MensajeEnrutamiento.php` | `tests/Feature/EnrutamientoApiTest.php` |

---

## 7. Observaciones y límites

1. La prueba de integración real se omite por defecto para que la suite no dependa de Docker; se ejecuta con `RABBITMQ_INTEGRATION_TEST=true`.
2. La DLQ está configurada y el código limita los reintentos, pero no se provocó un fallo artificial durante la demostración para no alterar datos.
3. Los consumidores de evidencia se ejecutaron con `--once`; el modo continuo también está implementado.
4. No se modificó el frontend ni se eliminaron funcionalidades de la práctica 3.1.
5. Los cambios permanecen en el árbol de trabajo de la rama `feature/practica-3.2-enrutamiento-filtrado`; no se realizaron commits, push ni merge.

---

## 8. Conclusión

La práctica cumple los cuatro criterios evaluados:

- **Content-Based Router** con tres destinos de negocio y derivación de tipos desconocidos.
- **Message Filter** previo al router, con rechazo efectivo, motivo registrado y sin publicación.
- **Integración real** con el proceso de pedidos y con RabbitMQ, conservando la funcionalidad de 3.1.
- **Pruebas y documentación** completas, con seis casos ejecutados, suite automatizada y evidencias guiadas.
