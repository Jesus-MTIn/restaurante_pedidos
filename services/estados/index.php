<?php
/**
 * Servicio de prueba: estados (Practica 2.5).
 * Ejecutar: php -S 127.0.0.1:8002 services/estados/index.php
 */
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

header('Content-Type: application/json; charset=utf-8');

$simular = $_GET['simular'] ?? null;
if ($simular === '500') {
    http_response_code(500);
    echo json_encode(['error' => 'error interno simulado']);
    exit;
}
if ($simular === '404') {
    http_response_code(404);
    echo json_encode(['error' => 'recurso no encontrado']);
    exit;
}
if ($simular === 'invalido') {
    http_response_code(200);
    echo '{json invalido';
    exit;
}
if ($simular === 'timeout') {
    sleep(10);
    echo json_encode(['solicitud_id' => 101, 'estado' => 'pendiente']);
    exit;
}

if ($method === 'GET' && preg_match('#^/estados/(\d+)$#', $uri, $m)) {
    $id = (int) $m[1];
    echo json_encode(['solicitud_id' => $id, 'estado' => 'pendiente']);
    exit;
}

http_response_code(404);
echo json_encode(['error' => 'ruta no encontrada']);
