# Reglas de enrutamiento y filtrado — Práctica 3.2

Implementación real:

- Filtro: `app/Services/Mensajeria/MessageFilter.php`
- Router: `app/Services/Mensajeria/ContentBasedRouter.php`
- Orquestación: `app/Services/Mensajeria/EnrutadorMensajes.php`
- Topología: `app/Services/Mensajeria/RabbitMQTopology.php`

---

## 1. Tabla definitiva de reglas

| N.º | Tipo de mensaje | Condición de aceptación | Decisión del filtro | Routing key | Cola / destino | Consumidor | Justificación | Resultado esperado |
|---:|---|---|---|---|---|---|---|---|
| 1 | `pedido.creado` | `datos.estado = pendiente` y estructura válida | Aceptado | `pedido.creado` | `pedidos.creados` | `PedidoCreadoConsumer` | Un pedido nuevo debe entrar a preparación. | HTTP 202; mensaje en `pedidos.creados`; consumidor registra el pedido. |
| 2 | `pedido.confirmado` | `datos.estado = confirmado` y estructura válida | Aceptado | `pedido.confirmado` | `pedidos.confirmados` | `PedidoConfirmadoConsumer` | Un pedido confirmado debe notificarse al área de preparación. | HTTP 202; mensaje en `pedidos.confirmados`; consumidor registra la confirmación. |
| 3 | `pedido.cancelado` | `datos.estado = cancelado` y estructura válida | Aceptado | `pedido.cancelado` | `pedidos.cancelados` | `PedidoCanceladoConsumer` | Una cancelación debe registrarse por separado para auditoría operativa. | HTTP 202; mensaje en `pedidos.cancelados`; consumidor registra la cancelación. |
| 4 | Cualquier tipo desconocido con formato válido (ej. `pedido.desconocido`) | Estructura válida; el filtro no aplica regla de estado | Aceptado para revisión | `pedido.no_enrutable` | `pedidos.no_enrutables` | `MensajeNoEnrutableConsumer` | No se debe descartar silenciosamente un evento no reconocido. | HTTP 202; mensaje en `pedidos.no_enrutables`; estado `en_revision`; ningún consumidor de negocio lo procesa. |
| 5 | `pedido.confirmado` con `datos.estado = cancelado` | Estructura válida, pero estado incoherente con el tipo | **Rechazado** | — | Ninguna cola de negocio | Ninguno | Evita publicar una confirmación falsa o contradictoria. | HTTP 409; `estado = filtrado`; `filtro_motivo` registrado; ninguna cola recibe el mensaje. |
| 6 | `pedido.creado` con `datos.estado = confirmado` | Estructura válida, pero estado incoherente | **Rechazado** | — | Ninguna cola de negocio | Ninguno | Un evento de creación no puede nacer confirmado. | HTTP 409; `estado = filtrado`. |
| 7 | Cualquier tipo con campo obligatorio ausente (ej. sin `prioridad`) | Estructura inválida | No llega al filtro | — | Ninguna | Ninguno | La validación estructural debe rechazar antes de cualquier decisión de negocio. | HTTP 422; `errors.prioridad`; no se crea registro ni se publica. |
| 8 | Cualquier tipo con `id` no UUID, prioridad inválida, `datos.estado` inválido o `pedido_id` inexistente | Estructura inválida | No llega al filtro | — | Ninguna | Ninguno | Protege el contrato y la integridad referencial. | HTTP 422; errores detallados. |

---

## 2. Reglas del Message Filter

El filtro solo evalúa mensajes que ya pasaron la validación estructural.

```text
pedido.creado      -> datos.estado debe ser "pendiente"
pedido.confirmado  -> datos.estado debe ser "confirmado"
pedido.cancelado   -> datos.estado debe ser "cancelado"
tipo desconocido   -> se acepta y se deja pasar al router
```

Si no se cumple:

- No se llama al `ContentBasedRouter`.
- No se llama al publicador.
- Se actualiza el registro a `estado = filtrado`.
- Se guarda `filtro_resultado = rechazado` y `filtro_motivo`.
- Se conserva `message_id` y `correlation_id`.
- Se registra el log `mensaje.filtro_rechazado`.

---

## 3. Reglas del Content-Based Router

```php
private const REGLAS = [
    'pedido.creado' => 'pedidos.creados',
    'pedido.confirmado' => 'pedidos.confirmados',
    'pedido.cancelado' => 'pedidos.cancelados',
];
```

Cualquier tipo fuera del mapa se resuelve como:

```text
destino     = pedidos.no_enrutables
routing_key = pedido.no_enrutable
conocido    = false
```

El router devuelve la decisión; no publica. La publicación la realiza `RabbitMQRoutingPublisher` con el exchange `pedidos.routing`.

---

## 4. Topología RabbitMQ

| Elemento | Valor |
|---|---|
| Exchange | `pedidos.routing` |
| Tipo | `direct` |
| Durable | Sí |
| Auto-delete | No |
| Cola creados | `pedidos.creados` |
| Cola confirmados | `pedidos.confirmados` |
| Cola cancelados | `pedidos.cancelados` |
| Cola no enrutables | `pedidos.no_enrutables` |
| DLX | `pedidos.routing.dlx` |
| DLQ | `pedidos.routing.dlq` |
| Routing key DLQ | `fallido` |

Bindings verificados con `rabbitmqctl list_bindings`:

```text
pedidos.routing -> pedidos.creados        pedido.creado
pedidos.routing -> pedidos.confirmados    pedido.confirmado
pedidos.routing -> pedidos.cancelados     pedido.cancelado
pedidos.routing -> pedidos.no_enrutables  pedido.no_enrutable
pedidos.routing.dlx -> pedidos.routing.dlq fallido
```

---

## 5. Garantías de exclusividad

- El exchange es `direct`: una routing key solo coincide con el binding exacto.
- Cada mensaje se publica una sola vez.
- Cada cola de negocio tiene un único consumidor esperado.
- El consumidor verifica el `tipo` antes de procesar; si no coincide, rechaza el mensaje y lo registra como `tipo_inesperado`.
- La idempotencia por `message_id` evita reprocesar un mensaje ya completado.
- La idempotencia de publicación evita volver a publicar un `id` ya publicado.

---

## 6. Mensajes no enrutables

No se descartan. Se envían a `pedidos.no_enrutables` y el consumidor de revisión los deja en `estado = en_revision` con un resultado descriptivo. Esto permite revisión manual sin afectar a los consumidores de negocio.

---

## 7. Mensajes filtrados

No se publican. Quedan en la tabla `mensajes_enrutamiento` con `estado = filtrado` y el motivo. La respuesta HTTP es 409. Esto permite demostrar que el filtro se ejecutó antes del router y antes de RabbitMQ.

---

## 8. Mensajes inválidos

No llegan al filtro ni al router. La validación lanza `ValidationException` y el endpoint responde 422. No se crea registro en `mensajes_enrutamiento`, lo que demuestra que no hubo publicación.
