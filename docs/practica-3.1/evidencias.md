# Evidencias - Práctica 3.1

1. **RabbitMQ activo**
   - Aplicación: Docker Desktop / terminal.
   - Comando: `docker compose up -d` y `docker ps`.
   - Debe aparecer: contenedor `estacionburger-rabbitmq` en estado `Up`.
   - Imagen: `01-rabbitmq-activo.png`.
   - Demuestra: broker real en ejecución.

2. **Panel de RabbitMQ**
   - Aplicación: navegador.
   - URL: http://127.0.0.1:15672.
   - Debe aparecer: cola `pedidos.notificaciones`.
   - Imagen: `02-panel-rabbitmq.png`.

3. **Publicación asíncrona (HTTP 202)**
   - Aplicación: Postman.
   - Petición: POST `{{base_url}}/api/v1/pedidos/{{pedido_id}}/notificacion-asincrona`.
   - Debe aparecer: HTTP 202 y `correlation_id`.
   - Imagen: `03-asincrona-202.png`.

4. **Consumidor procesando**
   - Aplicación: terminal.
   - Comando: `php artisan mensajes:consumir-notificaciones --once`.
   - Debe aparecer: "Mensaje procesado y ACK enviado".
   - Imagen: `04-consumidor-ack.png`.

5. **Consulta de estado**
   - Aplicación: Postman.
   - Petición: GET `{{base_url}}/api/v1/mensajes/{{correlation_id}}/estado`.
   - Debe aparecer: `estado_procesamiento = completado`.
   - Imagen: `05-estado-completado.png`.

6. **Prueba síncrona**
   - Aplicación: Postman.
   - Petición: POST `{{base_url}}/api/v1/pedidos/{{pedido_id}}/notificacion-sincrona`.
   - Debe aparecer: HTTP 200 y `duracion_ms`.
   - Imagen: `06-sincrona-200.png`.

7. **Pruebas automatizadas**
   - Aplicación: terminal.
   - Comando: `php artisan test`.
   - Debe aparecer: `51 passed`.
   - Imagen: `07-tests.png`.
```