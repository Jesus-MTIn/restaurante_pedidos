<?php
/**
 * Servicio de prueba: usuarios (Practica 2.5).
 * Ejecutar: php -S 127.0.0.1:8001 services/usuarios/index.php
 */
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

header('Content-Type: application/json; charset=utf-8');

// Simulacion de fallos via query string: ?simular=500|404|invalido|timeout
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
    echo json_encode(['id' => 7, 'nombre' => 'Ana']);
    exit;
}

if ($method === 'GET' && preg_match('#^/usuarios/(\d+)$#', $uri, $m)) {
    $id = (int) $m[1];
    if ($id === 7) {
        echo json_encode(['id' => 7, 'nombre' => 'Ana']);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'usuario no encontrado']);
    }
    exit;
}

http_response_code(404);
echo json_encode(['error' => 'ruta no encontrada']);
