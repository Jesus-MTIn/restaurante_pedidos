# Informe de práctica - Tema 3.1

## 1. Proceso seleccionado

Procesamiento de notificaciones asociadas a pedidos.

## 2. Justificación de ejecución asíncrona

La notificación no necesita bloquear la respuesta al cliente. Publicar un mensaje y procesarlo después permite responder rápido, desacoplar componentes y tolerar indisponibilidad temporal del consumidor.

## 3. Productor, cola y consumidor

- Productor: endpoint REST que valida el pedido, construye el mensaje y lo publica en RabbitMQ.
- Cola: `pedidos.notificaciones` (durable, mensajes persistentes).
- Consumidor: comando Artisan independiente que valida, procesa y confirma ACK.

## 4. Funcionamiento de correlation_id

Se genera o preserva en el productor, se incluye en el mensaje JSON, se registra en los logs del consumidor y se almacena en `procesamientos_mensaje`. Permite rastrear la operación de extremo a extremo.

## 5. Resultados de las pruebas

- Pruebas automatizadas: `php artisan test` -> 51 passed, 127 assertions.
- Prueba manual asíncrona: respuesta HTTP 202 y procesamiento posterior completado.
- Prueba manual síncrona: respuesta HTTP 200 con `duracion_ms = 27`.
- Correlación verificada mediante endpoint de estado.

## 6. Comparación síncrona y asíncrona

La versión síncrona bloquea la respuesta hasta terminar. La asíncrona responde al publicar y delega el procesamiento al consumidor.

## 7. Dificultad encontrada y solución

La librería php-amqplib requería la extensión `sockets` y el autoload no se había regenerado tras la instalación. Se habilitó `extension=sockets` en `php.ini` y se ejecutó `composer dump-autoload`.

## 8. Conclusiones

Se implementó una comunicación asíncrona real con RabbitMQ, productor, consumidor, correlación, persistencia, DLQ y pruebas automatizadas, sin alterar la lógica principal del proyecto.
```