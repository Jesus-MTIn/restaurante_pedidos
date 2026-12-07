# Guía de capturas - Práctica 2.4

## Preparación (sin borrar datos existentes)

No usar `migrate:fresh` porque elimina los datos existentes.

Si la base de datos local ya está inicializada, ejecutar únicamente:

```bash
php artisan db:seed --class=PedidosPruebaSeeder
php artisan serve
```

Si se parte de una base de datos vacía (solo la primera vez):

```bash
php artisan migrate
php artisan db:seed
php artisan db:seed --class=PedidosPruebaSeeder
php artisan serve
```

El seeder `PedidosPruebaSeeder` es idempotente: si se ejecuta más de una vez no duplica los pedidos de prueba.

Usuarios de prueba (ficticios, credenciales del entorno local):
- admin@estacionburger.test (rol admin)
- cliente1@estacionburger.test (rol user, cliente_id = 1)
- cliente2@estacionburger.test (rol user, cliente_id = 2)

No se incluyen contraseñas ni cabeceras `Authorization` completas en esta documentación.

## Pedidos de prueba creados

| ID real | Cliente propietario | Usuario de prueba | Estado inicial | Endpoint de ejemplo | Resultado HTTP esperado |
|---|---|---|---|---|---|
| 1 | 1 - Juan Pérez | cliente1@estacionburger.test | pendiente | GET /api/v1/pedidos/1 | 200 (P1) |
| 2 | 1 - Juan Pérez | cliente1@estacionburger.test | confirmado | GET /api/v1/pedidos/2 | 200 |
| 3 | 1 - Juan Pérez | cliente1@estacionburger.test | en_preparacion | GET /api/v1/pedidos/3 | 200 |
| 4 | 2 - María Gómez | cliente2@estacionburger.test | pendiente | GET /api/v1/pedidos/4 | 200 |
| 5 | 2 - María Gómez | cliente2@estacionburger.test | en_camino | GET /api/v1/pedidos/5 | 200 |
| 6 | 2 - María Gómez | cliente2@estacionburger.test | entregado | GET /api/v1/pedidos/6 | 200 |

## Figuras de código

### Figura 1 - Código de autenticación
- Abrir: `routes/api.php`
- Mostrar: `middleware('auth.basic')`.
- Pie: "Figura 1. Middleware de autenticación aplicado a las rutas de pedidos."

### Figura 2 - Código de autorización
- Abrir: `app/Policies/PedidoPolicy.php`
- Mostrar: métodos `view`, `create`, `updateEstado`.
- Pie: "Figura 2. Policy de autorización por propietario y rol."

### Figura 3 - Matriz de acceso
- Abrir: `evidencias/practica-2.4/matriz-acceso.json`.
- Pie: "Figura 3. Matriz de acceso de los endpoints protegidos."

## Pruebas de Postman

Base URL: `http://127.0.0.1:8000`

En Postman, usar la pestaña **Authorization → Type: Basic Auth** e indicar el usuario (email) y la contraseña del entorno local. No pegar cabeceras `Authorization` completas en la documentación.

### P1 — Acceso autorizado (HTTP 200)
- Método: GET
- URL: `http://127.0.0.1:8000/api/v1/pedidos/1`
- Authorization: Basic Auth con usuario `cliente1@estacionburger.test`
- Body: ninguno
- Resultado esperado: HTTP 200, `success = true`, `data.id = 1`

### P2 — Sin autenticación (HTTP 401)
- Método: GET
- URL: `http://127.0.0.1:8000/api/v1/pedidos/1`
- Authorization: ninguna (quitar la pestaña Authorization o desactivarla)
- Body: ninguno
- Resultado esperado: HTTP 401, `success = false`

### P3 — Usuario sin permisos (HTTP 403)
- Método: GET
- URL: `http://127.0.0.1:8000/api/v1/pedidos/1`
- Authorization: Basic Auth con usuario `cliente2@estacionburger.test`
- Body: ninguno
- Resultado esperado: HTTP 403, `success = false`

### P4 — Modificación por administrador (HTTP 200)
- Método: PATCH
- URL: `http://127.0.0.1:8000/api/v1/pedidos/4/estado`
- Authorization: Basic Auth con usuario `admin@estacionburger.test`
- Headers: `Content-Type: application/json`
- Body (raw JSON):
```json
{"estado":"confirmado"}
```
- Resultado esperado: HTTP 200, `data.estado = "confirmado"`

Nota: se usa el pedido con ID 4 porque está en estado `pendiente`, que permite la transición a `confirmado`. Si se desea repetir la prueba, ejecutar de nuevo `PedidosPruebaSeeder` no restablece estados; usar otro pedido en estado `pendiente` (ID 1) o reiniciar solo los pedidos de prueba.

### P5 — Modificación por usuario normal (HTTP 403)
- Método: PATCH
- URL: `http://127.0.0.1:8000/api/v1/pedidos/1/estado`
- Authorization: Basic Auth con usuario `cliente1@estacionburger.test`
- Headers: `Content-Type: application/json`
- Body (raw JSON):
```json
{"estado":"confirmado"}
```
- Resultado esperado: HTTP 403, `success = false`

## Figuras de evidencia

### Figura 4 - P1 acceso autorizado HTTP 200
- Petición: `GET http://127.0.0.1:8000/api/v1/pedidos/1` con Basic Auth `cliente1@estacionburger.test`.
- Resultado: HTTP 200, `success = true`.
- Pie: "Figura 4. P1: acceso autorizado a un pedido propio."

### Figura 5 - P2 sin autenticación HTTP 401
- Petición: `GET http://127.0.0.1:8000/api/v1/pedidos/1` sin credenciales.
- Resultado: HTTP 401.
- Pie: "Figura 5. P2: rechazo de solicitud sin autenticación."

### Figura 6 - P3 usuario sin permisos HTTP 403
- Petición: `GET http://127.0.0.1:8000/api/v1/pedidos/1` con Basic Auth `cliente2@estacionburger.test`.
- Resultado: HTTP 403.
- Pie: "Figura 6. P3: usuario autenticado sin permisos."

### Figura 7 - Modificación de estado por administrador
- Petición: `PATCH http://127.0.0.1:8000/api/v1/pedidos/4/estado` con Basic Auth admin, body `{"estado":"confirmado"}`.
- Resultado: HTTP 200.
- Pie: "Figura 7. Modificación de estado permitida al administrador."

### Figura 8 - Usuario normal no modifica estado
- Petición: misma PATCH con Basic Auth cliente1 sobre el pedido 1.
- Resultado: HTTP 403.
- Pie: "Figura 8. Restricción de modificación de estados a usuarios normales."

### Figura 9 - Exclusión de .env
- Abrir: `.gitignore` y verificar que `.env` está listado.
- Pie: "Figura 9. Exclusión de archivos de entorno del control de versiones."

### Figura 10 - Pruebas automatizadas
- Terminal: `php artisan test`.
- Mostrar: `42 passed` (resultado actual del proyecto).
- Pie: "Figura 10. Resultado de las pruebas automatizadas de seguridad."

### Figura 11 - Diagrama de componentes
- Abrir: `docs/practica-2.4/SEGURIDAD.md`, sección 8.
- Pie: "Figura 11. Diagrama de componentes de seguridad."

## URLs exactas

- P1: `GET http://127.0.0.1:8000/api/v1/pedidos/1`
- P2: `GET http://127.0.0.1:8000/api/v1/pedidos/1`
- P3: `GET http://127.0.0.1:8000/api/v1/pedidos/1`
- P4: `PATCH http://127.0.0.1:8000/api/v1/pedidos/4/estado`
- P5: `PATCH http://127.0.0.1:8000/api/v1/pedidos/1/estado`

## JSON válido para PATCH

```json
{"estado":"confirmado"}
```

## Capturas 11 y 12 - Transiciones de estado

Nota importante: desde el estado `pendiente` solo se permiten las transiciones
`confirmado` y `cancelado`. Enviar `entregado`, `en_preparacion` o `en_camino`
directamente devuelve HTTP 422 por regla de negocio (no es un error del sistema).

### Captura 11 - Administrador, transición válida (HTTP 200)
- Asegurar que el pedido 1 esté en estado `pendiente` (estado actual verificado).
- Método: PATCH
- URL: `http://127.0.0.1:8000/api/v1/pedidos/1/estado`
- Authorization: Basic Auth con usuario `admin@estacionburger.test`
- Headers: `Content-Type: application/json`
- Body (raw JSON):
```json
{"estado":"confirmado"}
```
- Resultado esperado: HTTP 200, `data.estado = "confirmado"`.

### Captura 12 - Usuario normal (HTTP 403)
- Método: PATCH
- URL: `http://127.0.0.1:8000/api/v1/pedidos/1/estado`
- Authorization: Basic Auth con usuario `cliente1@estacionburger.test`
- Headers: `Content-Type: application/json`
- Body (raw JSON):
```json
{"estado":"confirmado"}
```
- Resultado esperado: HTTP 403, `success = false`.

## Comando para volver a ejecutar el seeder

```bash
php artisan db:seed --class=PedidosPruebaSeeder
```
