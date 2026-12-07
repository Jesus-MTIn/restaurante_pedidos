# Comandos reproducibles - Práctica 2.4

## Preparación (sin borrar datos)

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

## P1 - Acceso autorizado

```bash
curl -i http://127.0.0.1:8000/api/v1/pedidos/1 \
  -H "Authorization: Basic $(printf 'cliente1@estacionburger.test:<tu_password>' | base64)"
```

## P2 - Sin autenticación

```bash
curl -i http://127.0.0.1:8000/api/v1/pedidos/1
```

## P3 - Usuario sin permisos

```bash
curl -i http://127.0.0.1:8000/api/v1/pedidos/1 \
  -H "Authorization: Basic $(printf 'cliente2@estacionburger.test:<tu_password>' | base64)"
```

## Modificación de estado por administrador

```bash
curl -i -X PATCH http://127.0.0.1:8000/api/v1/pedidos/4/estado \
  -H "Content-Type: application/json" \
  -H "Authorization: Basic $(printf 'admin@estacionburger.test:<tu_password>' | base64)" \
  -d '{"estado":"confirmado"}'
```

## Modificación por usuario normal

```bash
curl -i -X PATCH http://127.0.0.1:8000/api/v1/pedidos/1/estado \
  -H "Content-Type: application/json" \
  -H "Authorization: Basic $(printf 'cliente1@estacionburger.test:<tu_password>' | base64)" \
  -d '{"estado":"confirmado"}'
```

## Pruebas automatizadas

```bash
php artisan test
```
