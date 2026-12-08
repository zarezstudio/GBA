<?php
declare(strict_types=1);
require_once __DIR__ . '/_comun.php';
iniciar_api();

try {
    exigir_metodo('GET');
    exigir_rol(['operador', 'supervisor']);
    $procesos = conexion_bd()->query(
        "SELECT pp.id AS proceso_id, m.id AS movimiento_salida_id,
                m.tarima, m.producto_clave, p.descripcion AS producto,
                m.cantidad AS cantidad_entrada, m.unidad AS unidad_entrada,
                a.nombre AS almacen_origen, m.fecha_movimiento
         FROM procesos_produccion pp
         JOIN movimientos m ON m.id = pp.movimiento_salida_id
         JOIN productos p ON p.clave = m.producto_clave
         JOIN almacenes a ON a.id = m.almacen_origen_id
         WHERE pp.estado = 'Pendiente'
         ORDER BY m.fecha_movimiento, m.id"
    )->fetchAll();
    responder_json($procesos);
} catch (Throwable $error) {
    error_api($error);
}
