# Contrato JSON de mensajes — Práctica 3.2

Implementación: `app/Services/Mensajeria/ValidadorContratoMensaje.php`  
Consumidores: `app/Services/Mensajeria/Consumidores/*`  
Endpoint de diagnóstico: `POST /api/v1/mensajes/enrutar`

---

## 1. Estructura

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

---

## 2. Campos

| Campo | Tipo | Obligatorio | Regla | Descripción |
|---|---|---|---|---|
| `id` | string UUID | Sí | `uuid` | Identificador único del mensaje. Se usa como `message_id` en RabbitMQ y en la tabla `mensajes_enrutamiento`. |
| `tipo` | string | Sí | `max:100`, regex `^[a-z][a-z0-9_.-]*$` | Tipo de evento. **No** se valida con `in` para permitir tipos desconocidos. |
| `prioridad` | string | Sí | `in:alta,media,baja` | Prioridad del mensaje. |
| `correlation_id` | string | Sí | `max:100` | Identificador de correlación. Se conserva en logs, RabbitMQ y base de datos. |
| `datos` | object | Sí | `array` y no lista JSON | Datos del evento. |
| `datos.pedido_id` | integer | Sí | `min:1`, `exists:pedidos,id` | Pedido asociado. Debe existir en la base de datos. |
| `datos.estado` | string | Sí | `in:` estados válidos de `Pedido` | Estado observado en el evento. |
| `datos.codigo` | string | No | `max:50` | Código legible del pedido (`PED-000007`). Se usa en la proyección de los consumidores. |

Estados válidos de `Pedido` (`Pedido::ESTADOS_VALIDOS`):

```text
pendiente, confirmado, en_preparacion, en_camino, entregado, cancelado
```

Prioridades permitidas:

```text
alta, media, baja
```

---

## 3. Ejemplos por tipo

### `pedido.creado`

```json
{
  "id": "11111111-1111-4111-8111-111111111111",
  "tipo": "pedido.creado",
  "prioridad": "media",
  "correlation_id": "practica-32-caso-01",
  "datos": {
    "pedido_id": 7,
    "estado": "pendiente",
    "codigo": "PED-000007"
  }
}
```

### `pedido.confirmado`

```json
{
  "id": "22222222-2222-4222-8222-222222222222",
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

### `pedido.cancelado`

```json
{
  "id": "33333333-3333-4333-8333-333333333333",
  "tipo": "pedido.cancelado",
  "prioridad": "alta",
  "correlation_id": "practica-32-caso-03",
  "datos": {
    "pedido_id": 8,
    "estado": "cancelado",
    "codigo": "PED-000008"
  }
}
```

### Tipo desconocido estructuralmente válido

```json
{
  "id": "44444444-4444-4444-8444-444444444444",
  "tipo": "pedido.desconocido",
  "prioridad": "media",
  "correlation_id": "practica-32-caso-04",
  "datos": {
    "pedido_id": 7,
    "estado": "confirmado"
  }
}
```

### Mensaje que el filtro rechaza

```json
{
  "id": "55555555-5555-4555-8555-555555555555",
  "tipo": "pedido.confirmado",
  "prioridad": "alta",
  "correlation_id": "practica-32-caso-05",
  "datos": {
    "pedido_id": 8,
    "estado": "cancelado"
  }
}
```

La estructura es válida, pero la regla de negocio no: un evento `pedido.confirmado` no puede tener estado `cancelado`.

### Mensaje inválido (sin `prioridad`)

```json
{
  "id": "66666666-6666-4666-8666-666666666666",
  "tipo": "pedido.creado",
  "correlation_id": "practica-32-caso-06",
  "datos": {
    "pedido_id": 7,
    "estado": "pendiente"
  }
}
```

---

## 4. Validaciones implementadas

| Validación | Implementación |
|---|---|
| Campos obligatorios | `required` |
| Tipos de datos | `string`, `integer`, `array` |
| Prioridades permitidas | `in:alta,media,baja` |
| Estructura de `datos` | `array` + verificación de que no sea una lista JSON |
| Identificador válido | `uuid` |
| Pedido existente | `exists:pedidos,id` |
| Estado válido | `in:` estados de `Pedido` |
| Tipo desconocido permitido | Sin regla `in`; solo regex de formato |
| Tipo con formato inválido | `regex` |

La validación se lanza con `ValidationException` y el controlador responde **HTTP 422** con la estructura estándar del proyecto:

```json
{
  "success": false,
  "message": "El mensaje no cumple el contrato JSON.",
  "data": null,
  "errors": {
    "prioridad": ["El campo prioridad es obligatorio."]
  }
}
```

---

## 5. Códigos HTTP del endpoint de diagnóstico

| Situación | HTTP | `success` | `data.estado` |
|---|---|---|---|
| Mensaje válido y publicado | 202 | true | `publicado` |
| Tipo desconocido enviado a revisión | 202 | true | `no_enrutable` |
| Mensaje rechazado por el filtro | 409 | false | `filtrado` |
| Mensaje ya publicado (mismo `id`) | 200 | true | `duplicado` |
| Error de validación estructural | 422 | false | — |
| Error de transporte RabbitMQ | 503 | false | `error_transporte` |

> **Importante:** el 202 significa “aceptado y publicado en una cola”, no “procesado por un consumidor”. El procesamiento se verifica después con `GET /api/v1/mensajes/enrutamiento/{message_id}` o por `correlation_id`.

---

## 6. Persistencia de trazabilidad

Tabla: `mensajes_enrutamiento`  
Modelo: `app/Models/MensajeEnrutamiento.php`

Campos principales:

| Campo | Uso |
|---|---|
| `message_id` | `id` del contrato. Único. |
| `correlation_id` | Correlación de extremo a extremo. |
| `tipo`, `prioridad`, `pedido_id`, `datos` | Contenido validado. |
| `estado` | `validado`, `filtrado`, `enrutado`, `no_enrutable`, `publicado`, `en_revision`, `procesado`, `fallido`. |
| `destino`, `routing_key` | Decisión del router. |
| `filtro_resultado`, `filtro_motivo` | Decisión del filtro. |
| `consumidor`, `resultado_procesamiento` | Evidencia del consumidor. |
| `intentos`, `error` | Reintentos y fallos. |
| `fecha_publicacion`, `fecha_procesamiento` | Marcas temporales. |

No se almacenan credenciales ni secretos.
