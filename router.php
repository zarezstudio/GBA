<?php
declare(strict_types=1);
require_once __DIR__ . '/api/config/rutas.php';

$rutaSolicitud = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$identificador = $_GET['route'] ?? null;
if (!is_string($identificador) && preg_match('#^/app/([a-f0-9]{64})/?$#', $rutaSolicitud, $coincidencias)) {
    $identificador = $coincidencias[1];
}

if (is_string($identificador)) {
    $paginaArchivo = archivo_ruta_opaca($identificador);
    if ($paginaArchivo === null || !is_file($paginaArchivo)) {
        header('Location: /', true, 302);
        exit;
    }
    header('Content-Type: text/html; charset=utf-8');
    header('X-Content-Type-Options: nosniff');
    readfile($paginaArchivo);
    exit;
}

$rutaRelativa = trim($rutaSolicitud, '/');
$rutasApiPermitidas = [
    'api/autenticacion.php',
    'api/inicializar.php',
    'api/catalogos.php',
    'api/movimientos.php',
    'api/historial.php',
    'api/ordenes.php',
    'api/existencias.php',
    'api/tarimas.php',
    'api/producciones.php',
    'api/lineas.php',
    'api/importar.php',
];
$recursosPermitidos = ['css/main.css', 'js/app.js', 'img/gba-alimentos-logo.png'];

if ($rutaSolicitud === '/') {
    return false;
}
if (in_array($rutaRelativa, $rutasApiPermitidas, true) || in_array($rutaRelativa, $recursosPermitidos, true)) {
    return false;
}

http_response_code(404);
exit;
