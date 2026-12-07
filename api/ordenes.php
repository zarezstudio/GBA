<?php
declare(strict_types=1);
require_once __DIR__ . '/_comun.php';
iniciar_api();

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $usuario = exigir_rol(['supervisor', 'gerencia']);
        responder_json(listar_ordenes_usuario($usuario));
    }
    exigir_metodo('POST');
    $usuario = exigir_rol(['supervisor']);
    $datos = datos_solicitud();
    $accion = texto_escalar($datos, 'accion');
    if ($accion === 'crear') {
        $cliente = texto_escalar($datos, 'cliente');
        $claveProducto = strtoupper(texto_escalar($datos, 'producto_clave'));
        $cantidad = cantidad_positiva($datos['cantidad'] ?? null);
        if ($cliente === '') {
            throw new InvalidArgumentException('El cliente es obligatorio.');
        }
        $conexion = conexion_bd();
        $conexion->beginTransaction();
        $clave = siguiente_folio($conexion, 'orden_compra');
        $consultaProducto = $conexion->prepare('SELECT unidad FROM productos WHERE clave = ? AND activo = 1');
        $consultaProducto->execute([$claveProducto]);
        $unidad = $consultaProducto->fetchColumn();
        if ($unidad === false) {
            throw new DomainException('El producto seleccionado no existe.');
        }
        $insercion = $conexion->prepare(
            'INSERT INTO ordenes_compra (clave, cliente, producto_clave, cantidad, unidad)
             VALUES (?, ?, ?, ?, ?)'
        );
        $insercion->execute([$clave, $cliente, $claveProducto, $cantidad, $unidad]);
        $conexion->commit();
        responder_json(['correcto' => true, 'folio' => $clave], 201);
    }
    if ($accion === 'estado') {
        $clave = strtoupper(texto_escalar($datos, 'clave'));
        $estado = texto_escalar($datos, 'estado');
        if ($estado !== 'Cancelada') {
            throw new InvalidArgumentException('El único cambio manual permitido es cancelar una PO abierta.');
        }
        $consulta = conexion_bd()->prepare('SELECT estado FROM ordenes_compra WHERE clave = ? FOR UPDATE');
        $conexion = conexion_bd();
        $conexion->beginTransaction();
        $consulta->execute([$clave]);
        $actual = $consulta->fetchColumn();
        if ($actual === false) {
            throw new DomainException('La PO indicada no existe.');
        }
        if ($actual !== 'Abierta') {
            throw new DomainException('Solo se puede cancelar una PO que siga abierta.');
        }
        $actualizacion = $conexion->prepare('UPDATE ordenes_compra SET estado = ? WHERE clave = ?');
        $actualizacion->execute([$estado, $clave]);
        $conexion->commit();
        responder_json(['correcto' => true]);
    }
    throw new InvalidArgumentException('Acción de PO no válida.');
} catch (Throwable $error) {
    if (isset($conexion) && $conexion->inTransaction()) {
        $conexion->rollBack();
    }
    error_api($error);
}
