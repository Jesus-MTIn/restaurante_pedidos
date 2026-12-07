# Práctica 3.1 - Infraestructura de comunicación asíncrona

## Objetivo

Implementar un mecanismo real de comunicación asíncrona para el procesamiento de notificaciones asociadas a pedidos, usando Laravel como productor, RabbitMQ como broker y un consumidor independiente.

## Proceso seleccionado

Procesamiento de notificaciones asociadas a pedidos. Cuando un pedido válido existe, Laravel publica un mensaje en RabbitMQ. Un consumidor independiente procesa la notificación posteriormente y registra el resultado en la base de datos.

## Arquitectura

Cliente / Postman -> API REST Laravel -> Productor -> RabbitMQ -> Cola `pedidos.notificaciones` -> Consumidor independiente -> Base de datos.

Componentes:
- Productor: `NotificacionPedidoController::asincrona` + `NotificacionPedidoService::solicitarAsincrona`.
- Broker: RabbitMQ (Docker Compose).
- Cola: `pedidos.notificaciones` (durable).
- Exchange: `pedidos.eventos` (topic, durable).
- DLQ: `pedidos.notificaciones.dlq` vía `pedidos.dlx`.
- Consumidor: `php artisan mensajes:consumir-notificaciones`.
- Persistencia: tabla `procesamientos_mensaje`.

## Tecnologías

- Laravel 13, PHP 8.3.
- RabbitMQ 3.13 (management).
- php-amqplib/php-amqplib 3.7.
- SQLite.
- Docker Compose.

## Requisitos previos

- PHP 8.3 con extensión `sockets` habilitada.
- Composer.
- Docker Desktop (para RabbitMQ).
- Node no requerido para esta práctica.

## Instalación

```powershell
composer install
php artisan migrate
```

## Configuración (sin secretos)

Variables en `.env`:

```env
RABBITMQ_HOST=127.0.0.1
RABBITMQ_PORT=5672
RABBITMQ_USER=guest
RABBITMQ_PASSWORD=guest
RABBITMQ_VHOST=/
RABBITMQ_EXCHANGE=pedidos.eventos
RABBITMQ_QUEUE=pedidos.notificaciones
RABBITMQ_ROUTING_KEY=pedido.notificacion_solicitada
RABBITMQ_DLX_EXCHANGE=pedidos.dlx
RABBITMQ_DLX_QUEUE=pedidos.notificaciones.dlq
RABBITMQ_MAX_RETRIES=3
NOTIFICACION_DELAY_MS=0
```

No subir `.env`. Usar `.env.example` como plantilla.

## Iniciar RabbitMQ

```powershell
docker compose up -d
```

Panel de administración: http://127.0.0.1:15672 (usuario/contraseña del entorno local).

## Iniciar Laravel

```powershell
php artisan serve --host=127.0.0.1 --port=8000
```

## Iniciar el consumidor

Modo continuo:

```powershell
php artisan mensajes:consumir-notificaciones
```

Procesar un solo mensaje:

```powershell
php artisan mensajes:consumir-notificaciones --once
```

## Cómo ejecutar cada prueba

### PRUEBA 1: Mensaje válido
1. Iniciar RabbitMQ, Laravel y el consumidor.
2. Enviar 3 peticiones POST a `/api/v1/pedidos/1/notificacion-asincrona`.
3. Verificar en RabbitMQ (panel o CLI) que los mensajes llegan a la cola.
4. Verificar que el consumidor los procesa (logs).
5. Consultar `/api/v1/mensajes/{correlation_id}/estado`.

### PRUEBA 2: Consumidor detenido
1. Detener solo el consumidor (Ctrl+C).
2. Publicar un mensaje válido.
3. Verificar respuesta HTTP 202.
4. Verificar que el mensaje queda pendiente en RabbitMQ.
5. Reiniciar el consumidor y confirmar procesamiento.

### PRUEBA 3: Mensaje inválido
1. Enviar POST con `correlation_id` mayor a 100 caracteres.
2. Verificar HTTP 422 y que no se publica mensaje.

### PRUEBA 4: Correlación
1. Verificar que el mismo `correlation_id` aparece en la respuesta, en los logs del productor, en los logs del consumidor y en el registro de la base de datos.

## Cómo consultar los mensajes

```powershell
curl -u "usuario:contraseña" http://127.0.0.1:8000/api/v1/mensajes/{correlation_id}/estado
```

## Cómo comprobar la correlación

El `correlation_id` se genera o preserva en el productor, se propaga en el mensaje JSON, se registra en los logs del consumidor y se almacena en `procesamientos_mensaje`.

## Problemas comunes y soluciones

- `Class PhpAmqpLib\Connection\AMQPStreamConnection not found`: ejecutar `composer dump-autoload`.
- RabbitMQ no disponible: verificar Docker Desktop y `docker compose up -d`.
- El consumidor no procesa: verificar credenciales y vhost en `.env`.
- Mensajes fallidos: revisar tabla `procesamientos_mensaje` y la cola DLQ.

## Detener servicios

```powershell
# Detener consumidor: Ctrl+C en su terminal
# Detener Laravel: Ctrl+C en su terminal
docker compose down
```
