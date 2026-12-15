<?php
declare(strict_types=1);
require_once __DIR__ . '/_comun.php';
iniciar_api();

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $usuario = exigir_rol(['supervisor', 'gerencia']);
        $filtros = [
            'tarima' => trim((string) ($_GET['tarima'] ?? '')),
            'producto_clave' => strtoupper(trim((string) ($_GET['producto_clave'] ?? ''))),
        ];
        responder_json(listar_movimientos($filtros));
    }
    exigir_metodo('POST');
    $usuario = exigir_rol(['operador', 'supervisor']);
    $datos = datos_solicitud();
    $resultado = ($datos['tipo_movimiento'] ?? '') === 'entrada_produccion'
        && array_key_exists('resultados', $datos)
        ? crear_resultados_produccion($usuario, $datos)
        : crear_movimiento($usuario, $datos);
    responder_json($resultado, 201);
} catch (Throwable $error) {
    error_api($error);
}
