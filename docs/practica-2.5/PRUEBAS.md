# Pruebas - Practica 2.5

## Pruebas automatizadas
Archivo: `tests/Feature/ResumenSolicitudTest.php`

Ejecutar:
```
php artisan test
```

Casos cubiertos:
1. `test_resumen_exitoso`: ambos servicios responden correctamente -> HTTP 200 y JSON unificado.
2. `test_fallo_servicio_usuarios_http_500`: servicio usuarios devuelve HTTP 500 -> HTTP 502.
3. `test_fallo_servicio_estados_http_404`: servicio estados devuelve HTTP 404 -> HTTP 502.
4. `test_timeout_servicio`: servicio usuarios lanza ConnectionException -> HTTP 502.
5. `test_correlation_id_existente_se_conserva_y_propaga`: se reutiliza y propaga el Correlation ID.
6. `test_correlation_id_ausente_se_genera`: se genera automaticamente un UUID.
7. `test_json_invalido_servicio`: servicio devuelve JSON invalido -> HTTP 502.
8. `test_respuesta_502_no_expone_trazas`: la respuesta 502 no incluye trace ni exception.

Las pruebas usan `Http::fake()` y no dependen de servicios externos reales.

## Pruebas manuales con servicios HTTP reales
1. Iniciar los tres servicios (ver README).
2. Ejecutar Escenario A, B y C de Postman.
3. Verificar el log en `storage/logs/laravel.log`.

## Verificacion de no regresion
Ejecutar la suite completa:
```
php artisan test
```
Resultado esperado: todas las pruebas existentes (pedidos, seguridad, normalizacion) y las nuevas pasan.
