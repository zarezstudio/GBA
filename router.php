<?php
declare(strict_types=1);

$rutas = [
    '6551941d943562b51e9b78c2c7d5ed9a' => __DIR__ . '/captura/panel.html',
    '4bd4a8f0566d4cb699c5681b89a740d2' => __DIR__ . '/automatizar/automatizar.html',
    'bf0881e6371756482a53129d67c44bf0' => __DIR__ . '/kardex/historial.html',
    '994a9dc9d43433153fb6cfab9cc452de' => __DIR__ . '/existencias/reporte.html',
    'bb7e9c485827654233470f0f7af954d4' => __DIR__ . '/ordenes/ordenes.html',
    'decc25d702fdd38935be0f9b1412e581' => __DIR__ . '/catalogos/catalogos.html',
    'c6de3ec324aa4186b249e9679f195fe0' => __DIR__ . '/importacion/importacion.html',
];

$rutaSolicitud = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$identificador = $_GET['route'] ?? null;
if (!is_string($identificador) && preg_match('#^/app/([a-f0-9]{32})/?$#', $rutaSolicitud, $coincidencias)) {
    $identificador = $coincidencias[1];
}

if (is_string($identificador)) {
    $paginaArchivo = $rutas[$identificador] ?? null;
    if ($paginaArchivo === null || !is_file($paginaArchivo)) {
        http_response_code(404);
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
