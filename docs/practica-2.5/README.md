# Practica 2.5 - Orquestacion y composicion de capacidades en un ecosistema distribuido

## 1. Nombre de la practica
Orquestacion y composicion de capacidades en un ecosistema distribuido (servicio de usuarios, servicio de estados y backend orquestador Laravel).

## 2. Objetivo general
Implementar y verificar una arquitectura de orquestacion HTTP en la que un backend Laravel (orquestador) consulte dos servicios independientes, valide sus respuestas y construya una respuesta JSON unificada, demostrando comunicacion entre servicios, manejo controlado de errores, timeouts, trazabilidad y propagacion de identificadores de correlacion.

## 3. Objetivos especificos
- Exponer un servicio independiente de usuarios en `http://127.0.0.1:8001`.
- Exponer un servicio independiente de estados en `http://127.0.0.1:8002`.
- Implementar el endpoint `GET /api/resumen-solicitud/{solicitudId}` en el orquestador Laravel.
- Consultar ambos servicios mediante HTTP real (cliente HTTP de Laravel).
- Validar respuestas y estructura JSON.
- Retornar HTTP 200 cuando todo funcione y HTTP 502 cuando falle un servicio.
- Propagar y validar `X-Correlation-ID`.
- Registrar errores en logs sin exponer detalles internos.
- Mantener las funcionalidades existentes de pedidos, autenticacion y autorizacion.

## 4. Tecnologias utilizadas
- PHP 8.3
- Laravel 13
- SQLite (proyecto existente)
- Cliente HTTP de Laravel (`Illuminate\Support\Facades\Http`)
- Servidores HTTP integrados de PHP (`php -S`) para los servicios de prueba
- PHPUnit 12 (pruebas automatizadas)
- Postman (verificacion manual)

## 5. Arquitectura implementada
Tres componentes logicos independientes:

- **Componente A - Servicio de usuarios** (`services/usuarios/index.php`, puerto 8001).
- **Componente B - Servicio de estados** (`services/estados/index.php`, puerto 8002).
- **Componente C - Backend orquestador Laravel** (puerto 8000).

El orquestador consulta por HTTP a ambos servicios, compone una respuesta unificada y gestiona errores y trazabilidad.

## 6. Descripcion de los componentes

### Servicio de usuarios
- Endpoint: `GET /usuarios/{id}`
- Respuesta exitosa (id 7): `{"id":7,"nombre":"Ana"}`
- Codigos: 200 OK, 404 si el usuario no existe.

### Servicio de estados
- Endpoint: `GET /estados/{solicitudId}`
- Respuesta: `{"solicitud_id":101,"estado":"pendiente"}`
- Codigos: 200 OK.

### Orquestador Laravel
- Endpoint: `GET /api/resumen-solicitud/{solicitudId}`
- No requiere autenticacion (endpoint de demostracion separado de las rutas protegidas).
- Consulta usuarios y estados, valida y compone JSON.

## 7. Endpoints
| Componente | Metodo | URL | Descripcion |
|---|---|---|---|
| Usuarios | GET | http://127.0.0.1:8001/usuarios/7 | Datos del usuario |
| Estados | GET | http://127.0.0.1:8002/estados/101 | Estado de la solicitud |
| Orquestador | GET | http://127.0.0.1:8000/api/resumen-solicitud/101 | Respuesta unificada |

## 8. Variables de entorno
En `.env` y `.env.example`:

```
USUARIOS_SERVICE_URL=http://127.0.0.1:8001
ESTADOS_SERVICE_URL=http://127.0.0.1:8002
```

Integradas en `config/services.php` bajo las claves `services.usuarios.url` y `services.estados.url`. No se codifican URLs en controladores.

## 9. Instrucciones de instalacion
1. Instalar dependencias: `composer install`
2. Copiar entorno: `copy .env.example .env` (si no existe) y generar key: `php artisan key:generate`
3. Crear base de datos SQLite: `php -r "file_exists('database/database.sqlite') || touch('database/database.sqlite');"` y migrar: `php artisan migrate`
4. (Opcional) Sembrar datos: `php artisan db:seed`

## 10. Comandos para iniciar los tres servicios
En tres terminales distintas:

```
php artisan serve --host=127.0.0.1 --port=8000
php -S 127.0.0.1:8001 services/usuarios/index.php
php -S 127.0.0.1:8002 services/estados/index.php
```

## 11. Pruebas en Postman
### Escenario A - Respuesta exitosa
- Request: `GET http://127.0.0.1:8000/api/resumen-solicitud/101`
- Header opcional: `X-Correlation-ID: 123e4567-e89b-42d3-a456-426614174000`
- Esperado: HTTP 200, JSON unificado, Correlation ID visible en respuesta y encabezado.

### Escenario B - Servicio no disponible
- Detener el servicio de estados.
- Repetir la solicitud.
- Esperado: HTTP 502, mensaje controlado, Correlation ID, registro del error en `storage/logs/laravel.log`.

### Escenario C - Servicio recuperado
- Volver a iniciar el servicio de estados.
- Repetir la solicitud.
- Esperado: HTTP 200.

### Simulacion de fallos en los servicios mock
Los servicios de prueba aceptan `?simular=500|404|invalido|timeout` para simular fallos sin detener el proceso. Ejemplo: `http://127.0.0.1:8002/estados/101?simular=500`.

## 12. Manejo de errores
- Servicio apagado, timeout, HTTP 500/404, JSON invalido o estructura incorrecta => HTTP 502.
- Respuesta publica: `{"mensaje":"No fue posible obtener el resumen de la solicitud.","correlation_id":"..."}`.
- Registro interno: servicio afectado, tipo de error, codigo HTTP (si existe), correlation ID y fecha/hora.
- No se exponen excepciones, rutas internas ni trazas.

## 13. Correlation ID
- Encabezado `X-Correlation-ID`.
- Si el cliente envia un valor valido, se reutiliza.
- Si no envia o es invalido, se genera un UUID.
- Se incluye en la respuesta JSON y en el encabezado HTTP de respuesta.
- Se propaga a ambos servicios HTTP.
- Se incluye en los logs de error.
- Validacion: solo caracteres alfanumericos, guion, guion bajo y punto, maximo 128 caracteres (evita inyeccion de encabezados).

## 14. Resultados esperados
- HTTP 200 con JSON unificado cuando ambos servicios responden correctamente.
- HTTP 502 con mensaje controlado ante cualquier fallo.
- Trazabilidad completa mediante Correlation ID y logs.

## 15. Conclusiones tecnicas
- La orquestacion HTTP permite componer capacidades distribuidas en una respuesta unica.
- La validacion de respuestas y el manejo controlado de errores evitan exponer detalles internos.
- El Correlation ID facilita la trazabilidad end-to-end.
- La separacion en controlador y servicio mantiene responsabilidades claras y el codigo mantenible.
- Las pruebas automatizadas con `Http::fake()` permiten verificar fallos sin depender de servicios reales.
