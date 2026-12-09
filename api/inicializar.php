<?php
declare(strict_types=1);
require_once __DIR__ . '/_comun.php';
iniciar_api();

try {
    exigir_metodo('GET');
    $usuario = exigir_autenticacion();
    $catalogos = [
        'productos' => conexion_bd()->query(
            'SELECT clave, descripcion, corte, medida, azucar, presentacion, unidad
             FROM productos WHERE activo = 1 ORDER BY clave'
        )->fetchAll(),
        'almacenes' => conexion_bd()->query(
            'SELECT id, nombre, descripcion FROM almacenes WHERE activo = 1 ORDER BY nombre'
        )->fetchAll(),
        'ordenes' => listar_ordenes_usuario($usuario),
        'usuarios' => [],
    ];
    if ($usuario['rol'] === 'supervisor') {
        $catalogos['usuarios'] = conexion_bd()->query(
            'SELECT id, nombre_usuario, nombre_visible, rol, activo FROM usuarios ORDER BY nombre_usuario'
        )->fetchAll();
    }
    $puedeConsultar = $usuario['rol'] !== 'operador';
    responder_json([
        'usuario' => $usuario,
        'rutas' => rutas_opacas_sesion(),
        'catalogos' => $catalogos,
        'existencias' => $puedeConsultar ? listar_existencias() : [],
        'movimientos' => $puedeConsultar ? listar_movimientos() : [],
        'ordenes' => $catalogos['ordenes'],
    ]);
} catch (Throwable $error) {
    error_api($error);
}
