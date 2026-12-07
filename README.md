# Estación Burger API

API REST para gestionar pedidos del sistema Estación Burger, desarrollada con Laravel. Implementa el intercambio de información semántica entre una aplicación cliente y el backend.

## Requisitos

- PHP 8.2 o superior (con extensiones pdo_sqlite, sqlite3, mbstring, openssl, etc.)
- Composer
- SQLite

## Instalación

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Configura `.env` con `DB_CONNECTION=sqlite`.

## Configuración de base de datos

Crea el archivo SQLite (opcional, Laravel lo crea al migrar):

```bash
touch database/database.sqlite
```

En Windows PowerShell:

```powershell
New-Item database/database.sqlite
```

## Migraciones y seeders

```bash
php artisan migrate --seed
```

## Ejecución

```bash
php artisan serve
```

La API quedará disponible en `http://127.0.0.1:8000`.

## Endpoints

- `POST /api/v1/pedidos` - Crear pedido (contrato original).
- `POST /api/v1/pedidos/origen-a` - Crear pedido desde origen A (formulario web) con normalizacion.
- `POST /api/v1/pedidos/origen-b` - Crear pedido desde origen B (servicio externo) con normalizacion.
- `GET /api/v1/pedidos/{id}` - Consultar pedido.
- `PATCH /api/v1/pedidos/{id}/estado` - Actualizar estado.

## Pruebas

```bash
php artisan test
```

## Verificador PowerShell

```powershell
powershell -ExecutionPolicy Bypass -File scripts/verificar-practica.ps1
```

El informe se genera en `docs/INFORME_VERIFICACION.md`.

## Documentación

- `docs/CONTRATOS_JSON.md`
- `docs/FLUJO_INTERCAMBIO.md`
- `docs/ARQUITECTURA.md`
- `docs/PRUEBAS.md`

## Práctica 3.4 - Arquitecturas reactivas y de eventos

Implementa un flujo publish/subscribe con evento de dominio `SolicitudCreada` y dos listeners independientes (`RegistrarAuditoria`, `NotificarResponsable`) con trazabilidad por `correlation_id`.

### Endpoints

- `POST /api/solicitudes` - Crear solicitud (emite evento tras persistencia confirmada).
- `GET /api/solicitudes/{id}` - Consultar solicitud.

### Comandos

```bash
php artisan migrate
php artisan event:list --event="App\Events\SolicitudCreada"
php artisan test --filter=SolicitudEventosTest
```

### Verificación PowerShell

```powershell
$env:API_AUTH_USER = "admin@estacionburger.test"
$env:API_AUTH_PASSWORD = "<PASSWORD_LOCAL>"
./scripts/verificar-practica-3.4.ps1 -BaseUrl "http://127.0.0.1:8000"
```

### Evidencias

- Colección Postman: `postman/collections/practica-3.4-arquitectura-eventos.json`
- Log estructurado: `storage/logs/solicitudes-eventos.log`
- Documentación: `docs/PRACTICA_3.4_ARQUITECTURA_EVENTOS.md`

## Práctica 4.1 - Docker (aislamiento de procesos)

### 1. Ejecutar Laravel localmente (sin Docker)

```powershell
composer install
Copy-Item .env.example .env
php artisan key:generate
php artisan migrate
php artisan serve --host=127.0.0.1 --port=8000
```

Comprobar salud:

```powershell
Invoke-WebRequest -Uri http://127.0.0.1:8000/api/health -UseBasicParsing
```

### 2. Construir la imagen

```powershell
docker build -t is803-api:v1 .
```

### 3. Proporcionar variables de entorno (sin secretos en la imagen)

1. Copiar la plantilla: `Copy-Item .env.docker.example .env.docker`
2. Generar una `APP_KEY` local y colocarla en `.env.docker` (no versionar el archivo).
3. Iniciar contenedores con `--env-file .env.docker` (las variables se inyectan en tiempo de ejecución, no en capas de la imagen).

### 4. Arrancar dos contenedores (misma imagen, distinto puerto anfitrión)

```powershell
docker run -d --name is803-api-1 -p 8001:8000 --env-file .env.docker is803-api:v1
docker run -d --name is803-api-2 -p 8002:8000 --env-file .env.docker is803-api:v1
```

### 5. Consultar endpoints de salud

```powershell
Invoke-WebRequest -Uri http://localhost:8001/api/health -UseBasicParsing
Invoke-WebRequest -Uri http://localhost:8002/api/health -UseBasicParsing
```

Respuesta esperada: HTTP 200 y `{"status":"ok"}`.

### 6. Detener un contenedor y verificar aislamiento

```powershell
docker stop is803-api-1
Invoke-WebRequest -Uri http://localhost:8001/api/health -UseBasicParsing  # debe fallar
Invoke-WebRequest -Uri http://localhost:8002/api/health -UseBasicParsing  # debe responder
```

### 7. ¿Por qué la segunda instancia sigue funcionando?

Cada `docker run` crea un contenedor independiente con su propio proceso y espacio de ejecución (filesystem/namespace de proceso). Ambos usan la misma imagen (`is803-api:v1`), pero no comparten proceso: detener `is803-api-1` solo finaliza ese contenedor; `is803-api-2` sigue ejecutándose.

### 8. Nota sobre `php artisan serve`

`php artisan serve` se usa únicamente como servidor de laboratorio para esta práctica. No está recomendado para producción; en producción se usaría un servidor web/gestor de procesos apropiado.

## Práctica 4.2 - Integración continua con GitHub Actions

### Workflow
- Ubicación: `.github/workflows/ci.yml`
- Nombre: **CI Laravel**
- Disparadores: `push` y `pull_request`

### Qué hace el pipeline
1. Descarga el código (`actions/checkout`).
2. Configura PHP 8.3, Composer y extensiones requeridas (`shivammathur/setup-php`).
3. Prepara `.env` desde `.env.example` y genera `APP_KEY`.
4. Instala dependencias (`composer install --no-interaction --prefer-dist`).
5. Prepara entorno de pruebas SQLite (según `phpunit.xml` / convenciones del proyecto).
6. Validación sintáctica: `php -l` sobre archivos PHP en `app`, `routes` y `tests`.
7. Ejecuta todas las pruebas: `php artisan test`.

### Consultar resultados en GitHub Actions
- En GitHub: pestaña **Actions** del repositorio -> workflow **CI Laravel** -> seleccionar la ejecución (run) y el job `verificar` para ver cada paso y logs.

### Fallo controlado (demostración)
- **Provocar fallo:** en `tests/Feature/HealthTest.php`, cambiar temporalmente la aserción esperada de `status` de `ok` a `error` (solo en la prueba, sin tocar el endpoint). Hacer commit y push en una rama con PR para ver el pipeline en rojo.
- **Corregir:** restaurar la aserción a `ok`, hacer commit y push; el pipeline vuelve a verde.
