# Casos de prueba — Práctica 3.2

Todos los casos se ejecutaron contra **RabbitMQ real** (exchange `pedidos.routing`, tipo `direct`) y consumidores Artisan reales.

- Backend: `http://127.0.0.1:8000`
- RabbitMQ: `http://127.0.0.1:15672`
- Autenticación HTTP: Basic Auth con usuarios de prueba locales.
- Endpoint de diagnóstico: `POST /api/v1/mensajes/enrutar`
- Trazabilidad: `GET /api/v1/mensajes/enrutamiento/correlacion/{correlation_id}`

> Las credenciales locales de prueba están en los seeders (`database/seeders/UserSeeder.php` y `PedidosPruebaSeeder.php`). No se documentan credenciales de producción.

---

## 0. Preparación de datos

### 0.1 Verificar pedidos de prueba

```powershell
php artisan migrate
php artisan tinker --execute="echo App\Models\Pedido::count();"
```

Si la base está vacía:

```powershell
php artisan db:seed --class=DatabaseSeeder
php artisan db:seed --class=PedidosPruebaSeeder
```

Los pedidos sembrados tienen códigos `PED-PRUEBA-*`. También se pueden crear pedidos con el endpoint real:

```http
POST /api/v1/pedidos
Authorization: Basic <credenciales>
Content-Type: application/json
```

```json
{
  "cliente_id": 1,
  "productos": [
    { "producto_id": 1, "cantidad": 1 },
    { "producto_id": 3, "cantidad": 1 }
  ],
  "entrega": {
    "direccion": "Calle Practica 3.2",
    "referencia": "Casa demo",
    "observaciones": "Caso de prueba",
    "latitud": -0.94886,
    "longitud": -80.63806
  }
}
```

### 0.2 Verificar topología

```powershell
docker exec estacionburger-rabbitmq rabbitmqctl list_exchanges name type durable
docker exec estacionburger-rabbitmq rabbitmqctl list_queues name messages consumers
docker exec estacionburger-rabbitmq rabbitmqctl list_bindings source_name destination_name routing_key
```

Deben existir `pedidos.routing`, `pedidos.creados`, `pedidos.confirmados`, `pedidos.cancelados` y `pedidos.no_enrutables`.

---

## Caso 1 — Primer tipo válido: `pedido.creado`

### Entrada

```json
{
  "id": "dbf0a00c-cda4-4c72-ae94-fa2459b05a94",
  "tipo": "pedido.creado",
  "prioridad": "media",
  "correlation_id": "practica-32-caso-01",
  "datos": {
    "pedido_id": 9,
    "estado": "pendiente"
  }
}
```

### Resultado esperado

- Validación correcta.
- Filtro aceptado.
- Destino `pedidos.creados`, routing key `pedido.creado`.
- Solo `PedidoCreadoConsumer` procesa el mensaje.
- HTTP 202.

### Resultado observado

```json
{
  "success": true,
  "message": "Mensaje aceptado y publicado para procesamiento asincrono.",
  "data": {
    "message_id": "dbf0a00c-cda4-4c72-ae94-fa2459b05a94",
    "correlation_id": "practica-32-caso-01",
    "tipo": "pedido.creado",
    "estado": "publicado",
    "publicado": true,
    "destino": "pedidos.creados",
    "routing_key": "pedido.creado",
    "filtro": {
      "aceptado": true,
      "regla": "coherencia_tipo_estado",
      "estado_esperado": "pendiente"
    }
  }
}
```

- Cola `pedidos.creados`: `1` mensaje; las demás colas de negocio: `0`.
- Consumidor: `PedidoCreadoConsumer`.
- Registro final: `estado = procesado`, `resultado = "Nuevo pedido PED-000009 registrado para preparacion. Estado observado: pendiente."`
- ACK registrado en `storage/logs/laravel.log` como `consumidor.ack_enviado`.

---

## Caso 2 — Segundo tipo válido: `pedido.confirmado`

### Entrada

```json
{
  "id": "42c43760-457c-455c-8b98-1dac1c8836e9",
  "tipo": "pedido.confirmado",
  "prioridad": "alta",
  "correlation_id": "practica-32-caso-02",
  "datos": {
    "pedido_id": 7,
    "estado": "confirmado"
  }
}
```

### Resultado esperado

- Validación correcta.
- Filtro aceptado.
- Destino `pedidos.confirmados`, routing key `pedido.confirmado`.
- Solo `PedidoConfirmadoConsumer` procesa el mensaje.
- HTTP 202.

### Resultado observado

- Respuesta HTTP 202 con `destino = pedidos.confirmados` y `routing_key = pedido.confirmado`.
- Cola `pedidos.confirmados`: `1` mensaje; las demás colas de negocio: `0`.
- Consumidor: `PedidoConfirmadoConsumer`.
- Registro final: `estado = procesado`, `resultado = "Pedido PED-000007 confirmado y disponible para preparacion. Estado observado: confirmado."`
- ACK registrado en logs.

---

## Caso 3 — Tercer tipo válido: `pedido.cancelado`

### Entrada

```json
{
  "id": "9dd23912-a000-49e2-883b-7200e9badd5a",
  "tipo": "pedido.cancelado",
  "prioridad": "alta",
  "correlation_id": "practica-32-caso-03",
  "datos": {
    "pedido_id": 8,
    "estado": "cancelado"
  }
}
```

### Resultado esperado

- Validación correcta.
- Filtro aceptado.
- Destino `pedidos.cancelados`, routing key `pedido.cancelado`.
- Solo `PedidoCanceladoConsumer` procesa el mensaje.
- HTTP 202.

### Resultado observado

- Respuesta HTTP 202 con `destino = pedidos.cancelados` y `routing_key = pedido.cancelado`.
- Cola `pedidos.cancelados`: `1` mensaje; las demás colas de negocio: `0`.
- Consumidor: `PedidoCanceladoConsumer`.
- Registro final: `estado = procesado`, `resultado = "Pedido PED-000008 cancelado; novedad de cancelacion registrada. Estado observado: cancelado."`
- ACK registrado en logs.

---

## Caso 4 — Tipo desconocido: `pedido.desconocido`

### Entrada

```json
{
  "id": "5ab9c713-47da-4688-8186-94803e1eb6c5",
  "tipo": "pedido.desconocido",
  "prioridad": "media",
  "correlation_id": "practica-32-caso-04",
  "datos": {
    "pedido_id": 7,
    "estado": "confirmado"
  }
}
```

### Resultado esperado

- Validación estructural correcta (el tipo no se rechaza con `in`).
- Filtro lo permite para revisión.
- Router lo envía a `pedidos.no_enrutables`.
- Ningún consumidor de negocio lo procesa.
- HTTP 202 con `estado = no_enrutable`.

### Resultado observado

```json
{
  "success": true,
  "message": "Mensaje estructuralmente valido enviado a revision (no enrutable).",
  "data": {
    "message_id": "5ab9c713-47da-4688-8186-94803e1eb6c5",
    "correlation_id": "practica-32-caso-04",
    "tipo": "pedido.desconocido",
    "estado": "no_enrutable",
    "publicado": true,
    "destino": "pedidos.no_enrutables",
    "routing_key": "pedido.no_enrutable",
    "motivo": "Tipo no reconocido; el mensaje fue enviado a revision.",
    "filtro": {
      "aceptado": true,
      "regla": "tipo_no_reconocido_se_permite_para_revision",
      "estado_esperado": null
    }
  }
}
```

- Cola `pedidos.no_enrutables`: `1` mensaje; colas de negocio: `0`.
- Consumidor: `MensajeNoEnrutableConsumer`.
- Registro final: `estado = en_revision`, `resultado = "Mensaje con tipo 'pedido.desconocido' enviado a revision manual; no fue procesado por consumidores de negocio. Pedido observado: PED-000007."`
- ACK registrado en logs.

---

## Caso 5 — Mensaje que no cumple el filtro

### Entrada

```json
{
  "id": "83aa3d5a-0ddb-422e-b16a-b60130fa6053",
  "tipo": "pedido.confirmado",
  "prioridad": "alta",
  "correlation_id": "practica-32-caso-05",
  "datos": {
    "pedido_id": 8,
    "estado": "cancelado"
  }
}
```

### Resultado esperado

- Validación estructural correcta.
- Message Filter rechaza por incoherencia `tipo/estado`.
- No se publica en ninguna cola de negocio.
- Se registra el motivo.
- Ningún consumidor de negocio procesa el mensaje.
- HTTP 409.

### Resultado observado

```json
{
  "success": false,
  "message": "Mensaje rechazado por el Message Filter; no fue publicado en colas de negocio.",
  "data": {
    "message_id": "83aa3d5a-0ddb-422e-b16a-b60130fa6053",
    "correlation_id": "practica-32-caso-05",
    "tipo": "pedido.confirmado",
    "estado": "filtrado",
    "publicado": false,
    "destino": null,
    "routing_key": null,
    "motivo": "El estado 'cancelado' no corresponde al tipo 'pedido.confirmado'; se esperaba 'confirmado'.",
    "filtro": {
      "aceptado": false,
      "regla": "coherencia_tipo_estado",
      "estado_esperado": "confirmado"
    }
  }
}
```

- Colas `pedidos.creados`, `pedidos.confirmados`, `pedidos.cancelados` y `pedidos.no_enrutables`: `0` mensajes.
- Registro final: `estado = filtrado`, `filtro_resultado = rechazado`, `consumidor = null`.
- Log: `mensaje.filtro_rechazado`.

---

## Caso 6 — Mensaje sin campo obligatorio (`prioridad`)

### Entrada

```json
{
  "id": "c1360f17-c529-4571-b7e2-5c06fc6deec3",
  "tipo": "pedido.creado",
  "correlation_id": "practica-32-caso-06",
  "datos": {
    "pedido_id": 7,
    "estado": "pendiente"
  }
}
```

### Resultado esperado

- Rechazo por validación estructural.
- HTTP 422.
- Mensaje de error comprensible.
- No se ejecuta el router.
- No se publica.
- Ningún consumidor procesa.

### Resultado observado

```json
{
  "success": false,
  "message": "El mensaje no cumple el contrato JSON.",
  "data": null,
  "errors": {
    "prioridad": [
      "El campo prioridad es obligatorio."
    ]
  }
}
```

- Colas de negocio: `0` mensajes.
- No existe registro en `mensajes_enrutamiento` para `practica-32-caso-06` (la validación ocurre antes de persistir).
- `GET /api/v1/mensajes/enrutamiento/correlacion/practica-32-caso-06` responde 404.

---

## Verificación adicional con el proceso real

Además del endpoint de diagnóstico, se verificó el flujo real:

| Caso | Petición real | Correlation ID | Resultado |
|---|---|---|---|
| 1 | `POST /api/v1/pedidos` | `practica-32-caso-01-real` | Pedido 7 creado; evento `pedido.creado`; `PedidoCreadoConsumer` procesó; ACK. |
| 2 | `PATCH /api/v1/pedidos/7/estado` con `confirmado` | `practica-32-caso-02-real` | Evento `pedido.confirmado`; `PedidoConfirmadoConsumer` procesó; ACK. |
| 3 | `PATCH /api/v1/pedidos/8/estado` con `cancelado` | `practica-32-caso-03-real` | Evento `pedido.cancelado`; `PedidoCanceladoConsumer` procesó; ACK. |

Mensajes reales observados:

- `c45170c8-be21-45e1-8054-29584ee24dae` (caso 1 real, pedido 7).
- `730ff873-08e0-4f8b-bbc3-476287bd9e9b` (caso 2 real, pedido 7).
- `fbc3f3a4-3931-4470-9de9-4e00fcee40b4` (caso 3 real, pedido 8).

---

## Resumen de colas observadas

| Momento | creados | confirmados | cancelados | no_enrutables |
|---|---:|---:|---:|---:|
| Tras caso 1, antes del consumidor | 1 | 0 | 0 | 0 |
| Tras caso 1, después del ACK | 0 | 0 | 0 | 0 |
| Tras caso 2, antes del consumidor | 0 | 1 | 0 | 0 |
| Tras caso 2, después del ACK | 0 | 0 | 0 | 0 |
| Tras caso 3, antes del consumidor | 0 | 0 | 1 | 0 |
| Tras caso 3, después del ACK | 0 | 0 | 0 | 0 |
| Tras caso 4, antes del consumidor | 0 | 0 | 0 | 1 |
| Tras caso 4, después del ACK | 0 | 0 | 0 | 0 |
| Tras caso 5 | 0 | 0 | 0 | 0 |
| Tras caso 6 | 0 | 0 | 0 | 0 |

Comando usado:

```powershell
docker exec estacionburger-rabbitmq rabbitmqctl list_queues name messages
```

---

## Pruebas automatizadas

```powershell
php artisan test
```

Resultado real:

```text
Tests: 90, Passed: 89, Skipped: 1, Assertions: 262
```

La prueba omitida es `RabbitMQEnrutamientoIntegracionTest`, que se ejecuta con:

```powershell
$env:RABBITMQ_INTEGRATION_TEST="true"
php artisan test --filter=RabbitMQEnrutamientoIntegracionTest
Remove-Item Env:RABBITMQ_INTEGRATION_TEST
```

Resultado real con RabbitMQ levantado:

```text
Tests: 1, Passed: 1, Assertions: 5
```
