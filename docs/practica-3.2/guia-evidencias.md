# Guía de evidencias — Práctica 3.2

Esta guía indica cómo obtener cada captura para el informe académico. No se inventan resultados: todas las rutas, comandos y cuerpos corresponden a la implementación real.

---

## Preparación general

### 1. Levantar RabbitMQ

```powershell
cd C:\Users\ASUS\Desktop\practica
docker compose up -d
docker ps
```

Verificar:

```powershell
docker exec estacionburger-rabbitmq rabbitmq-diagnostics -q ping
```

Panel: <http://127.0.0.1:15672>  
Credenciales: las definidas en `.env` (`RABBITMQ_USER`, `RABBITMQ_PASSWORD`).

### 2. Levantar Laravel

```powershell
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8000
```

### 3. Logs en tiempo real

PowerShell:

```powershell
Get-Content storage/logs/laravel.log -Wait -Tail 50
```

Docker (RabbitMQ):

```powershell
docker compose logs -f rabbitmq
```

### 4. Consumidores

Modo continuo (una terminal por consumidor):

```powershell
php artisan mensajes:consumir-pedidos-creados
php artisan mensajes:consumir-pedidos-confirmados
php artisan mensajes:consumir-pedidos-cancelados
php artisan mensajes:consumir-no-enrutables
```

Modo de un solo mensaje (recomendado para capturas):

```powershell
php artisan mensajes:consumir-pedidos-creados --once
php artisan mensajes:consumir-pedidos-confirmados --once
php artisan mensajes:consumir-pedidos-cancelados --once
php artisan mensajes:consumir-no-enrutables --once
```

Para detener un consumidor continuo: `Ctrl+C` en su terminal.

### 5. Postman

Importar:

```text
docs/practica-3.2/Practica_3_2_Enrutamiento_Filtrado.postman_collection.json
```

Configurar variables de colección:

- `base_url` = `http://127.0.0.1:8000`
- `usuario` = usuario cliente de prueba local
- `password` = contraseña local de prueba
- `usuario_admin` = usuario administrador local
- `password_admin` = contraseña local de administrador

No usar credenciales de producción.

---

## Captura 1 — Rama Git de la práctica 3.2

- **Título sugerido:** “Rama feature/practica-3.2-enrutamiento-filtrado”.
- **Aplicación:** PowerShell.
- **Comando:**

```powershell
git branch --show-current
git status --short
git branch -a
```

- **Qué debe verse:** `feature/practica-3.2-enrutamiento-filtrado` como rama actual y los archivos nuevos/modificados.
- **Qué demuestra:** trabajo individual en una rama independiente, sin commits ni push.

---

## Captura 2 — Estructura de archivos implementados

- **Título sugerido:** “Componentes de enrutamiento y filtrado”.
- **Aplicación:** Explorador de Windows o VS Code.
- **Ruta:** `app/Services/Mensajeria/`, `app/Console/Commands/`, `app/Http/Controllers/Api/V1/`, `tests/`.
- **Comando alternativo:**

```powershell
Get-ChildItem -Recurse app/Services/Mensajeria, app/Console/Commands, tests/Unit, tests/Feature | Select-Object FullName
```

- **Qué debe verse:** `MessageFilter.php`, `ContentBasedRouter.php`, `EnrutadorMensajes.php`, `RabbitMQTopology.php`, consumidores, comandos y pruebas.
- **Qué demuestra:** separación de responsabilidades y existencia real de los componentes.

---

## Captura 3 — Contrato JSON y validación

- **Título sugerido:** “Contrato de mensajes y validación estructural”.
- **Aplicación:** VS Code.
- **Archivos:**
  - `docs/practica-3.2/contrato-mensajes.md`
  - `app/Services/Mensajeria/ValidadorContratoMensaje.php`
- **Fragmento que debe aparecer:**

```php
'id' => ['required', 'string', 'uuid'],
'tipo' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_.-]*$/'],
'prioridad' => ['required', 'string', 'in:alta,media,baja'],
'correlation_id' => ['required', 'string', 'max:100'],
'datos' => ['required', 'array'],
'datos.pedido_id' => ['required', 'integer', 'min:1', 'exists:pedidos,id'],
'datos.estado' => ['required', 'string', 'in:' . implode(',', Pedido::ESTADOS_VALIDOS)],
```

- **Qué demuestra:** campos obligatorios, tipos, prioridades y que `tipo` no usa `in`.

---

## Captura 4 — Código del Message Filter

- **Título sugerido:** “Message Filter: regla de coherencia tipo-estado”.
- **Aplicación:** VS Code.
- **Archivo:** `app/Services/Mensajeria/MessageFilter.php`.
- **Fragmento que debe aparecer:**

```php
private const ESTADOS_ESPERADOS = [
    'pedido.creado' => 'pendiente',
    'pedido.confirmado' => 'confirmado',
    'pedido.cancelado' => 'cancelado',
];
```

y el bloque que devuelve `aceptado => false` con el motivo.

- **Qué demuestra:** el filtro decide antes del router y permite tipos desconocidos.

---

## Captura 5 — Código del Content-Based Router

- **Título sugerido:** “Content-Based Router: tres destinos y no_enrutables”.
- **Aplicación:** VS Code.
- **Archivo:** `app/Services/Mensajeria/ContentBasedRouter.php`.
- **Fragmento que debe aparecer:**

```php
private const REGLAS = [
    'pedido.creado' => self::DESTINO_CREADOS,
    'pedido.confirmado' => self::DESTINO_CONFIRMADOS,
    'pedido.cancelado' => self::DESTINO_CANCELADOS,
];
```

y el `resolver()` que devuelve `pedidos.no_enrutables` para tipos desconocidos.

- **Qué demuestra:** selección de un único destino según contenido, separada de la publicación.

---

## Captura 6 — Productor y publicación

- **Título sugerido:** “Productor real y publicación en pedidos.routing”.
- **Aplicación:** VS Code.
- **Archivos:**
  - `app/Services/Mensajeria/EventoPedidoService.php`
  - `app/Services/Mensajeria/EnrutadorMensajes.php`
  - `app/Services/Mensajeria/RabbitMQRoutingPublisher.php`
  - `app/Http/Controllers/Api/V1/PedidoController.php`
- **Fragmento que debe aparecer:**

```php
$this->eventos->publicarCreado($pedido, $correlationId);
```

y:

```php
$this->publicador->publicarEn($validado, $exchange, $ruta['routing_key']);
```

- **Qué demuestra:** el evento nace del proceso real de pedidos y se publica con la routing key elegida por el router.

---

## Captura 7 — Código de los tres consumidores

- **Título sugerido:** “Consumidores especializados por tipo de evento”.
- **Aplicación:** VS Code.
- **Archivos:**
  - `app/Services/Mensajeria/Consumidores/PedidoCreadoConsumer.php`
  - `app/Services/Mensajeria/Consumidores/PedidoConfirmadoConsumer.php`
  - `app/Services/Mensajeria/Consumidores/PedidoCanceladoConsumer.php`
  - `app/Services/Mensajeria/Consumidores/MensajeNoEnrutableConsumer.php`
- **Qué debe verse:** constantes `NOMBRE`, `TIPO`, actualización de `estado`, `consumidor`, `resultado_procesamiento` y `fecha_procesamiento`.
- **Qué demuestra:** cada consumidor tiene una responsabilidad concreta y verificable.

---

## Captura 8 — Exchange configurado en RabbitMQ

- **Título sugerido:** “Exchange pedidos.routing (direct, durable)”.
- **Aplicación:** panel de RabbitMQ (<http://127.0.0.1:15672>) o PowerShell.
- **Ruta en el panel:** *Exchanges* → `pedidos.routing`.
- **Comando alternativo:**

```powershell
docker exec estacionburger-rabbitmq rabbitmqctl list_exchanges name type durable
```

- **Qué debe verse:** `pedidos.routing` con tipo `direct` y `durable = true`.
- **Qué demuestra:** exchange real configurado.

---

## Captura 9 — Routing keys y bindings

- **Título sugerido:** “Bindings de pedidos.routing”.
- **Aplicación:** panel de RabbitMQ o PowerShell.
- **Ruta en el panel:** *Exchanges* → `pedidos.routing` → *Bindings*.
- **Comando:**

```powershell
docker exec estacionburger-rabbitmq rabbitmqctl list_bindings source_name destination_name routing_key
```

- **Qué debe verse:**

```text
pedidos.routing -> pedidos.creados        pedido.creado
pedidos.routing -> pedidos.confirmados    pedido.confirmado
pedidos.routing -> pedidos.cancelados     pedido.cancelado
pedidos.routing -> pedidos.no_enrutables  pedido.no_enrutable
```

- **Qué demuestra:** cada routing key tiene un único destino.

---

## Captura 10 — Colas de RabbitMQ

- **Título sugerido:** “Colas de negocio y cola de revisión”.
- **Aplicación:** panel de RabbitMQ o PowerShell.
- **Ruta en el panel:** *Queues*.
- **Comando:**

```powershell
docker exec estacionburger-rabbitmq rabbitmqctl list_queues name messages consumers
```

- **Qué debe verse:** `pedidos.creados`, `pedidos.confirmados`, `pedidos.cancelados`, `pedidos.no_enrutables`, `pedidos.routing.dlq`.
- **Qué demuestra:** topología real y separación de colas.

---

## Captura 11 — Caso 1 en Postman

- **Título sugerido:** “Caso 1: pedido.creado enrutado a pedidos.creados”.
- **Aplicación:** Postman.
- **Solicitud:** `POST {{base_url}}/api/v1/mensajes/enrutar`.
- **Headers:** `Content-Type: application/json`, `Accept: application/json`, Basic Auth.
- **Body:**

```json
{
  "id": "{{$guid}}",
  "tipo": "pedido.creado",
  "prioridad": "media",
  "correlation_id": "practica-32-caso-01",
  "datos": {
    "pedido_id": 9,
    "estado": "pendiente"
  }
}
```

- **Resultado esperado:** HTTP 202, `data.destino = pedidos.creados`, `data.routing_key = pedido.creado`.
- **Qué demuestra:** primer destino funcional y respuesta asíncrona correcta.

---

## Captura 12 — Consumidor del caso 1

- **Título sugerido:** “PedidoCreadoConsumer procesa el caso 1”.
- **Aplicación:** terminal + navegador/Postman.
- **Comando:**

```powershell
php artisan mensajes:consumir-pedidos-creados --once
```

- **Verificación:**

```powershell
Get-Content storage/logs/laravel.log -Tail 30 | Select-String "practica-32-caso-01"
```

o:

```http
GET /api/v1/mensajes/enrutamiento/correlacion/practica-32-caso-01
```

- **Qué debe verse:** `consumidor.mensaje_recibido`, `consumidor.mensaje_procesado`, `consumidor.ack_enviado`, `consumidor = PedidoCreadoConsumer`, `estado = procesado`.
- **Qué demuestra:** el mensaje no solo se publicó: fue consumido y confirmado con ACK.

---

## Captura 13 — Caso 2 en Postman

- **Título sugerido:** “Caso 2: pedido.confirmado enrutado a pedidos.confirmados”.
- **Body:**

```json
{
  "id": "{{$guid}}",
  "tipo": "pedido.confirmado",
  "prioridad": "alta",
  "correlation_id": "practica-32-caso-02",
  "datos": {
    "pedido_id": 7,
    "estado": "confirmado"
  }
}
```

- **Resultado esperado:** HTTP 202, `destino = pedidos.confirmados`.
- **Qué demuestra:** segundo destino funcional.

---

## Captura 14 — Consumidor del caso 2

- **Título sugerido:** “PedidoConfirmadoConsumer procesa el caso 2”.
- **Comando:**

```powershell
php artisan mensajes:consumir-pedidos-confirmados --once
```

- **Verificación:** logs con `PedidoConfirmadoConsumer` y `correlation_id = practica-32-caso-02`; estado `procesado`.
- **Qué demuestra:** exclusividad del consumidor de confirmaciones.

---

## Captura 15 — Caso 3 en Postman

- **Título sugerido:** “Caso 3: pedido.cancelado enrutado a pedidos.cancelados”.
- **Body:**

```json
{
  "id": "{{$guid}}",
  "tipo": "pedido.cancelado",
  "prioridad": "alta",
  "correlation_id": "practica-32-caso-03",
  "datos": {
    "pedido_id": 8,
    "estado": "cancelado"
  }
}
```

- **Resultado esperado:** HTTP 202, `destino = pedidos.cancelados`.
- **Qué demuestra:** tercer destino funcional.

---

## Captura 16 — Consumidor del caso 3

- **Título sugerido:** “PedidoCanceladoConsumer procesa el caso 3”.
- **Comando:**

```powershell
php artisan mensajes:consumir-pedidos-cancelados --once
```

- **Verificación:** logs con `PedidoCanceladoConsumer` y `correlation_id = practica-32-caso-03`; estado `procesado`.
- **Qué demuestra:** exclusividad del consumidor de cancelaciones.

---

## Captura 17 — Mensaje desconocido

- **Título sugerido:** “Tipo desconocido enviado a revisión”.
- **Body:**

```json
{
  "id": "{{$guid}}",
  "tipo": "pedido.desconocido",
  "prioridad": "media",
  "correlation_id": "practica-32-caso-04",
  "datos": {
    "pedido_id": 7,
    "estado": "confirmado"
  }
}
```

- **Resultado esperado:** HTTP 202, `data.estado = no_enrutable`, `data.destino = pedidos.no_enrutables`, `data.routing_key = pedido.no_enrutable`.
- **Qué demuestra:** la validación no rechaza el tipo desconocido y el router lo trata de forma controlada.

---

## Captura 18 — Destino no enrutable

- **Título sugerido:** “Cola pedidos.no_enrutables y consumidor de revisión”.
- **Aplicación:** RabbitMQ + terminal.
- **Comando:**

```powershell
docker exec estacionburger-rabbitmq rabbitmqctl list_queues name messages
php artisan mensajes:consumir-no-enrutables --once
```

- **Verificación:** la cola `pedidos.no_enrutables` tenía 1 mensaje antes del consumidor y 0 después; el registro queda `estado = en_revision`.
- **Qué demuestra:** el mensaje desconocido no se descarta y no lo procesa ningún consumidor de negocio.

---

## Captura 19 — Mensaje filtrado

- **Título sugerido:** “Message Filter rechaza pedido.confirmado con estado cancelado”.
- **Body:**

```json
{
  "id": "{{$guid}}",
  "tipo": "pedido.confirmado",
  "prioridad": "alta",
  "correlation_id": "practica-32-caso-05",
  "datos": {
    "pedido_id": 8,
    "estado": "cancelado"
  }
}
```

- **Resultado esperado:** HTTP 409, `success = false`, `data.estado = filtrado`, `data.publicado = false`, `data.motivo` con la regla de coherencia.
- **Qué demuestra:** el filtro se ejecuta antes del router y de RabbitMQ.

---

## Captura 20 — Registro del rechazo por el filtro

- **Título sugerido:** “Log mensaje.filtro_rechazado”.
- **Comando:**

```powershell
Get-Content storage/logs/laravel.log -Tail 100 | Select-String "mensaje.filtro_rechazado|practica-32-caso-05"
```

- **Qué debe verse:** `etapa = filtro`, `resultado = rechazado`, `regla = coherencia_tipo_estado`, `motivo`, `message_id` y `correlation_id`.
- **Qué demuestra:** el motivo queda registrado y es rastreable.

---

## Captura 21 — El mensaje filtrado no llegó a las colas

- **Título sugerido:** “Colas de negocio vacías tras el rechazo del filtro”.
- **Comando:**

```powershell
docker exec estacionburger-rabbitmq rabbitmqctl list_queues name messages
```

- **Qué debe verse:** `pedidos.creados`, `pedidos.confirmados`, `pedidos.cancelados` y `pedidos.no_enrutables` con `0` mensajes después del caso 5.
- **Qué demuestra:** el rechazo de negocio no genera publicación.

---

## Captura 22 — Mensaje sin campo obligatorio

- **Título sugerido:** “Validación estructural: HTTP 422 por falta de prioridad”.
- **Body:**

```json
{
  "id": "{{$guid}}",
  "tipo": "pedido.creado",
  "correlation_id": "practica-32-caso-06",
  "datos": {
    "pedido_id": 7,
    "estado": "pendiente"
  }
}
```

- **Resultado esperado:** HTTP 422, `errors.prioridad = ["El campo prioridad es obligatorio."]`.
- **Verificación adicional:** `GET /api/v1/mensajes/enrutamiento/correlacion/practica-32-caso-06` responde 404; no hay registro ni publicación.
- **Qué demuestra:** la validación se ejecuta antes del filtro, del router y de RabbitMQ.

---

## Captura 23 — Trazabilidad con el mismo correlation_id

- **Título sugerido:** “Trazabilidad extremo a extremo por correlation_id”.
- **Aplicación:** VS Code (log) + Postman + tabla.
- **Comandos:**

```powershell
Get-Content storage/logs/laravel.log -Tail 200 | Select-String "practica-32-caso-02"
```

```http
GET /api/v1/mensajes/enrutamiento/correlacion/practica-32-caso-02
```

- **Qué debe verse:** el mismo `correlation_id` en:
  - `mensaje.recibido`
  - `mensaje.validacion_aceptada`
  - `mensaje.filtro_aceptado`
  - `mensaje.routing`
  - `mensaje.publicado`
  - `consumidor.mensaje_recibido`
  - `consumidor.mensaje_procesado`
  - `consumidor.ack_enviado`
  - registro en `mensajes_enrutamiento`
- **Qué demuestra:** correlación de extremo a extremo entre productor, filtro, router, broker, consumidor y base de datos.

---

## Captura 24 — Resultado de las pruebas automatizadas

- **Título sugerido:** “Suite de pruebas: 89 aprobadas y 1 omitida”.
- **Comando:**

```powershell
php artisan test
```

- **Qué debe verse:** `tests: 90`, `passed: 89`, `skipped: 1`, `assertions: 262`.
- **Captura adicional opcional:** prueba real de integración:

```powershell
$env:RABBITMQ_INTEGRATION_TEST="true"
php artisan test --filter=RabbitMQEnrutamientoIntegracionTest
Remove-Item Env:RABBITMQ_INTEGRATION_TEST
```

- **Qué demuestra:** pruebas unitarias, funcionales y de integración real; la omitida es la que depende de Docker.

---

## Captura 25 — Diagrama del flujo de mensajes

- **Título sugerido:** “Flujo validación → filtro → router → colas → consumidores”.
- **Aplicación:** VS Code con extensión Mermaid o <https://mermaid.live>.
- **Archivo:** `docs/practica-3.2/flujo-mensajes.mmd`.
- **Qué debe verse:** productor, validación, decisión de validación, Message Filter, decisión de aceptación, Content-Based Router, exchange, routing keys, tres colas, tres consumidores, `no_enrutables`, registros de filtrado/inválidos y trazabilidad.
- **Qué demuestra:** diferencia visual entre filtrar (decidir si continúa) y enrutar (decidir a dónde va).

---

## Capturas que se pueden combinar

Para no inflar el informe:

- Capturas 3, 4 y 5 pueden ir en una sola figura de “componentes de negocio”.
- Capturas 8, 9 y 10 pueden ir en una sola figura de “topología RabbitMQ”.
- Capturas 11 y 12 pueden ir juntas (solicitud/respuesta + consumidor).
- Capturas 13 y 14 pueden ir juntas.
- Capturas 15 y 16 pueden ir juntas.
- Capturas 19, 20 y 21 pueden ir juntas como “evidencia del filtro”.
- Capturas 22 y 23 pueden ir juntas si se muestra el 422 y la ausencia de registro.
- Captura 24 puede ir en el anexo de pruebas.

---

## Procedimiento para demostrar el estado de una cola

1. Detener el consumidor continuo con `Ctrl+C` (o no iniciarlo).
2. Enviar el mensaje con Postman o `Invoke-RestMethod`.
3. Ejecutar:

```powershell
docker exec estacionburger-rabbitmq rabbitmqctl list_queues name messages
```

4. Capturar la cola con `messages = 1` y las demás en `0`.
5. Ejecutar el consumidor con `--once`.
6. Volver a listar las colas: el destino debe quedar en `0`.
7. Capturar el log con `consumidor.ack_enviado`.

Realizar estas comprobaciones solo sobre colas de desarrollo/prueba. No purgar colas de otras funcionalidades.
