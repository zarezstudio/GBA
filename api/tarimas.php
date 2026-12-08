<?php
declare(strict_types=1);
require_once __DIR__ . '/_comun.php';
iniciar_api();

try {
    exigir_metodo('GET');
    $tipoMovimiento = trim((string) ($_GET['tipo'] ?? ''));
    $usuario = $tipoMovimiento === 'ajuste_salida'
        ? exigir_rol(['supervisor'])
        : exigir_rol(['operador', 'supervisor']);
    $almacen = trim((string) ($_GET['almacen'] ?? ''));
    if ($almacen === '') {
        throw new InvalidArgumentException('Indica el almacén para consultar sus tarimas.');
    }
    responder_json(listar_tarimas_disponibles($almacen, $tipoMovimiento === 'ajuste_salida' && $usuario['rol'] === 'supervisor'));
} catch (Throwable $error) {
    error_api($error);
}
