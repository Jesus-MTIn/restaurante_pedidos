# Guia para informe academico - Practica 2.5

## 1. Introduccion
Contexto de los sistemas distribuidos, orquestacion y composicion de capacidades. Presentar el proyecto base (Estacion Burger API) y el alcance de la practica.

## 2. Objetivos
Objetivo general y objetivos especificos (ver README).

## 3. Fundamento teorico
- Arquitectura distribuida y microservicios.
- Comunicacion HTTP entre servicios.
- Orquestacion vs coreografia.
- Timeouts y manejo de fallos.
- Correlation ID y trazabilidad.
- Validacion de respuestas y contratos JSON.

## 4. Arquitectura de la solucion
- Diagrama de secuencia (Mermaid, ver DIAGRAMA.md).
- Descripcion de los tres componentes y sus puertos.
- Separacion controlador/servicio.
- Variables de entorno y configuracion.

## 5. Desarrollo de la implementacion
- Servicios mock (usuarios, estados).
- Orquestador: ResumenSolicitudController y ResumenSolicitudService.
- Manejo de errores y excepcion ServicioExternoException.
- Correlation ID: validacion, generacion, propagacion.

## 6. Pruebas realizadas
- Pruebas automatizadas (8 casos) con Http::fake().
- Pruebas manuales con servicios reales (Escenarios A, B, C).
- Verificacion de no regresion de la suite existente.

## 7. Resultados
Completar con resultados reales obtenidos (no inventar). Incluir capturas de evidencias.

## 8. Analisis del manejo de fallos
- Servicio apagado (conexion fallida) -> HTTP 502.
- Timeout -> HTTP 502.
- HTTP 500/404 -> HTTP 502.
- JSON invalido/estructura incorrecta -> HTTP 502.
- No se exponen trazas ni detalles internos.
- Registro interno con servicio, tipo, codigo HTTP, correlation ID y fecha.

## 9. Conclusiones
Conclusiones tecnicas (ver README) y lecciones aprendidas.

## 10. Anexos y evidencias
- Capturas de evidencias (ver EVIDENCIAS.md).
- Codigo fuente relevante.
- Comandos de ejecucion.
- Rama Git utilizada.
