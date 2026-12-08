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

## Práctica 4.3 - Aprovisionamiento de entornos (Docker Compose)

### 1. Componentes (5 nodos) y responsabilidades

| Componente | Nombre (servicio/contenedor) | Rol | Puerto |
|---|---|---|---|
| Cliente | Host Windows (PowerShell/Postman) | Consume la API y archivos vía HTTP | N/A |
| Proxy inverso | `proxy` / `eb-proxy` (NGINX) | Punto de entrada único; enruta `/api/` y `/files/` | `127.0.0.1:8080 -> 8080` (único publicado) |
| Backend | `backend` / `eb-backend` (Laravel/PHP) | API Estación Burger (`php artisan serve`) | `8000` interno (no publicado) |
| Base de datos | `postgres` / `eb-postgres` (PostgreSQL 16) | Persistencia relacional del backend | `5432` interno (no publicado) |
| File Server | `fileserver` / `eb-fileserver` (NGINX) | Sirve archivos estáticos de prueba | `8081` interno (no publicado) |

### 2. Diagrama (Mermaid)

```mermaid
flowchart LR
    C[Cliente\nWindows PowerShell/Postman] -->|http://localhost:8080/api/*| P[Proxy NGINX\nproxy :8080]
    C -->|http://localhost:8080/files/*| P
    P -->|/api/ -> http://backend:8000| B[Backend Laravel\nbackend :8000]
    P -->|/files/ -> http://fileserver:8081/| F[File Server NGINX\nfileserver :8081]
    B -->|DB_HOST=postgres:5432| D[(PostgreSQL\npostgres :5432)]

    subgraph red_app[red app_net]
      P
      B
      F
    end
    subgraph red_db[red db_net - privada]
      B
      D
    end
```

Ubicación del diagrama: esta sección del `README.md` (y referencia en `docs/` no requerida para esta práctica).

### 3. Ruta de las peticiones
- `Cliente -> http://localhost:8080/api/health` -> `proxy` (NGINX :8080) -> `backend` (Laravel :8000) -> responde JSON.
- `Cliente -> http://localhost:8080/files/prueba.txt` -> `proxy` -> `fileserver` (NGINX :8081) -> archivo estático.
- `backend -> postgres:5432` (solo red privada `db_net`).

### 4. Configuración de NGINX (proxy)
- Archivo: `docker/nginx/default.conf`.
- Escucha en `8080`.
- `/api/` usa `proxy_pass http://backend:8000;` (conserva la ruta original).
- `/files/` usa `proxy_pass http://fileserver:8081/;`.
- Cabeceras reenviadas: `Host`, `X-Real-IP`, `X-Forwarded-For`, `X-Forwarded-Proto`, `X-Request-ID`.
- El contenedor proxy incluye `curl` (Dockerfile en `docker/nginx/Dockerfile`) para verificar conectividad interna.

### 5. Variables de entorno
- Plantilla sin secretos: `.env.entorno.example` (versionada).
- Archivo real de laboratorio: `.env.entorno` (local, **no versionado**, excluido en `.gitignore` y `.dockerignore`).
- Variables mínimas: `APP_KEY`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`.
- Docker Compose se ejecuta con: `docker compose --env-file .env.entorno ...` (las credenciales se inyectan en tiempo de ejecución, no se escriben en `compose.yaml`/Dockerfile/NGINX).

### 6. Comandos de ejecución (PowerShell)
```powershell
# Preparar entorno local (sin versionar)
Copy-Item .env.entorno.example .env.entorno
# Generar APP_KEY y completar DB_PASSWORD en .env.entorno

# Levantar servicios
docker compose --env-file .env.entorno up -d --build

# Migraciones en PostgreSQL
docker compose --env-file .env.entorno exec backend php artisan migrate --force

# Ver contenedores
docker compose --env-file .env.entorno ps

# Comprobación interna proxy -> backend
docker compose --env-file .env.entorno exec proxy curl -i http://backend:8000/api/health

# Validar y recargar NGINX
docker compose --env-file .env.entorno exec proxy nginx -t
docker compose --env-file .env.entorno exec proxy nginx -s reload

# Comprobaciones desde cliente Windows
curl.exe -i http://localhost:8080/api/health
curl.exe -i http://localhost:8080/files/prueba.txt

# PostgreSQL no debe estar publicado en el host
Test-NetConnection -ComputerName 127.0.0.1 -Port 5432
```

### 7. Por qué PostgreSQL no es accesible directamente desde el cliente
- El servicio `postgres` no publica puertos (`ports`) al anfitrión; solo expone `5432` dentro de la red Docker privada `db_net`.
- Solo `backend` y `postgres` están en `db_net`, por lo que el cliente Windows no tiene ruta directa al puerto 5432 del contenedor.

### 8. Dependencia crítica del proxy respecto al backend
- El proxy NGINX depende del backend para enrutar `/api/`. Si `backend` no está disponible, el proxy puede seguir corriendo, pero las rutas `/api/*` devolverán error de upstream (502/504). El endpoint `/files/*` puede seguir funcionando si `fileserver` está activo.

## Práctica 4.4 - Estabilidad operativa, observabilidad y resiliencia (G06/G07)

### Arquitectura (Mermaid)
```mermaid
flowchart LR
    C[Cliente\nPowerShell/curl.exe] -->|http://localhost:8080/api/*| P[Proxy NGINX\neb-proxy :8080]
    C -->|/files/*| P
    P -->|round robin /api/| B1[backend1 Laravel\neb-backend-1 :8000\nINSTANCE_ID=api-1]
    P -->|round robin /api/| B2[backend2 Laravel\neb-backend-2 :8000\nINSTANCE_ID=api-2]
    P -->|/files/| F[fileserver NGINX\neb-fileserver :8081]
    B1 -->|pgsql :5432| D[(PostgreSQL\neb-postgres)]
    B2 -->|pgsql :5432| D

    subgraph app_net
      P
      B1
      B2
      F
    end
    subgraph db_net
      B1
      B2
      D
    end
```

### Servicios y puertos
| Servicio | Contenedor | Puerto host | Puerto interno | Red | Nota |
|---|---|---:|---:|---|---|
| proxy | eb-proxy | 127.0.0.1:8080 | 8080 | app_net | Único publicado |
| backend1 | eb-backend-1 | 127.0.0.1:8001 | 8000 | app_net, db_net | INSTANCE_ID=api-1 |
| backend2 | eb-backend-2 | 127.0.0.1:8002 | 8000 | app_net, db_net | INSTANCE_ID=api-2 |
| postgres | eb-postgres | (no publicado) | 5432 | db_net | volumen `postgres_data` |
| fileserver | eb-fileserver | (no publicado) | 8081 | app_net | /files/prueba.txt |

### Health vs Readiness
- `GET /api/health` (liveness): responde **200** si el proceso Laravel está vivo; **no depende** de PostgreSQL. Respuesta: `{"status":"ok","instance_id":"api-1"}`.
- `GET /api/ready` (readiness): verifica dependencia real con PostgreSQL (`SELECT 1`, timeout de conexión razonable). Si DB ok -> **200** `{"ready":true,"instance_id":"..."}`. Si DB falla -> **503** `{"ready":false,"instance_id":"..."}`. No expone credenciales ni detalles internos. Se recupera automáticamente cuando PostgreSQL vuelve (sin reiniciar Laravel).

### Correlation ID
- Middleware `App\Http\Middleware\CorrelationId`: recibe `X-Correlation-ID` (o genera UUID si falta), lo propaga en la request, lo devuelve en la respuesta y lo registra.
- NGINX preserva el `X-Correlation-ID` del cliente o genera uno (`$request_id`) y lo reenvía a Laravel (mismo ID en NGINX y app).
- Logs de health/ready incluyen: `correlation_id`, timestamp, ruta, método, código HTTP, `instance_id`, tiempo de respuesta (ms), resultado. Fallos de readiness se registran como warning sin datos sensibles.
- Logs de acceso NGINX incluyen: correlation_id, status, upstream, upstream_status, request_time, upstream_response_time.

### Upstream NGINX (balanceo/failover)
- `upstream api_cluster` con `backend1:8000` y `backend2:8000` (`max_fails=1 fail_timeout=5s`, round robin).
- `proxy_next_upstream error timeout;` + `proxy_next_upstream_tries 2;` (máx. 2 intentos por solicitud, solo errores de conexión/timeouts).
- **No** se reintenta por HTTP 503 (para observar fallo real de readiness/DB) ni `non_idempotent`.
- Timeouts: `proxy_connect_timeout 2s`, `proxy_read_timeout/send_timeout 10s`.
- DNS Docker: `resolver 127.0.0.11` + `resolve` en upstream (zona compartida) para redescubrir IP tras reinicio de instancia.

### Comandos PowerShell reproducibles (usar `-f compose.yaml`)
```powershell
# Levantar
docker compose -f compose.yaml --env-file .env.entorno up -d --build
docker compose -f compose.yaml --env-file .env.entorno ps

# G06-A (Postgres UP): 3 health + 3 ready
1..3 | % { curl.exe -s -i http://localhost:8080/api/health }
1..3 | % { curl.exe -s -i http://localhost:8080/api/ready }

# G06-B (Postgres DOWN)
docker compose -f compose.yaml --env-file .env.entorno stop postgres
1..3 | % { curl.exe -s -i http://localhost:8080/api/health }   # debe 200
1..3 | % { curl.exe -s -i http://localhost:8080/api/ready }    # debe 503
# Consultar logs por correlation_id conocido
docker compose -f compose.yaml --env-file .env.entorno logs backend1 backend2 | Select-String "<CORRELATION_ID>"

# G06-C (Postgres restaurado)
docker compose -f compose.yaml --env-file .env.entorno start postgres
# esperar healthy
docker compose -f compose.yaml --env-file .env.entorno ps postgres
1..3 | % { curl.exe -s -i http://localhost:8080/api/health }
1..3 | % { curl.exe -s -i http://localhost:8080/api/ready }

# G07-A (balanceo normal, 10 requests)
docker compose -f compose.yaml --env-file .env.entorno exec proxy nginx -t
1..10 | % { $r=curl.exe -s http://localhost:8080/api/health; $ts=Get-Date -Format HH:mm:ss.fff; "$ts $r" }

# G07-B (caída backend1)
docker compose -f compose.yaml --env-file .env.entorno stop backend1
1..5 | % { $r=curl.exe -s -w " HTTP:%{http_code} TIME:%{time_total}" http://localhost:8080/api/health; "$r" }

# G07-C (recuperación)
docker compose -f compose.yaml --env-file .env.entorno start backend1
Start-Sleep -Seconds 8
1..10 | % { $r=curl.exe -s http://localhost:8080/api/health; $ts=Get-Date -Format HH:mm:ss.fff; "$ts $r" }
```

### Interpretación de códigos / fallos
- **200**: servicio OK (health vivo; ready con DB disponible).
- **503**: readiness detecta DB no disponible (fallo esperado en escenario B); NGINX no lo reintenta.
- **502/504**: error del proxy/upstream (backend caído o timeout). Con 2 instancias y reintento limitado en error/timeout, puede haber un intento transitorio más lento y luego respuesta 200 desde la instancia sana.
- **Acción por fallo**: DB caída -> detener/confirmar postgres, observar 503 en ready (health sigue 200), restaurar postgres y verificar recuperación a 200. Instancia caída -> detener backend, observar failover/reintento, arrancar backend y confirmar que vuelve al pool.

### Límites y riesgos
- Balanceo round robin no garantiza alternancia perfecta en cada muestra; distribuye carga.
- Failover depende de `max_fails/fail_timeout` y de timeouts; puede haber 1 petición más lenta por reintento.
- Reintentar POST puede duplicar operaciones no idempotentes (por eso no se usa `non_idempotent` ni reintentos por 503).
- Readiness depende de la red/DB; timeout acotado evita cuelgues largos pero la latencia de fallo puede aproximarse al timeout configurado.