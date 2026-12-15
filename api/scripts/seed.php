<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/config/database.php';

try {
    cargar_entorno();
    $conexion = conexion_bd();
    $esquema = file_get_contents(dirname(__DIR__, 2) . '/database/schema.sql');
    foreach (array_filter(array_map('trim', explode(';', $esquema))) as $sentencia) {
        $conexion->exec($sentencia);
    }

    $usuarios = [
        ['operador', 'Operador de planta', 'operador', 'operador123'],
        ['supervisor', 'Supervisor de almacén', 'supervisor', 'supervisor123'],
        ['gerencia', 'Gerencia', 'gerencia', 'gerencia123'],
    ];
    $insercionUsuario = $conexion->prepare(
        'INSERT IGNORE INTO usuarios (nombre_usuario, nombre_visible, rol, hash_contrasena, es_demo)
         VALUES (?, ?, ?, ?, 1)'
    );
    foreach ($usuarios as [$nombre_usuario, $nombre, $rol, $contrasena]) {
        $insercionUsuario->execute([$nombre_usuario, $nombre, $rol, password_hash($contrasena, PASSWORD_DEFAULT)]);
    }

    $productos = [
        ['FRESCA', 'Fresa fresca recibida', 'Fresca', 'kg', 'Sin azúcar', 'Granel', 'kg'],
        ['FC12N', 'Fresa cubo 1/2 natural', 'Cubo 1/2', 'Natural', 'Sin azúcar', 'Cubeta 30 lbs', 'cubetas'],
        ['FC38A', 'Fresa cubo 3/8 con azúcar 4+1', 'Cubo 3/8', '4+1', 'Con azúcar', 'Cubeta 28 lbs', 'cubetas'],
        ['FREN', 'Fresa entera natural', 'Entera', 'Natural', 'Sin azúcar', 'Cubeta 30 lbs', 'cubetas'],
        ['FPUR', 'Puré de fresa natural', 'Puré', 'Natural', 'Sin azúcar', 'Barril 400 lbs', 'barriles'],
        ['FDES', 'Fresa despatada (semi PT)', 'Despatada', 'Granel', 'Sin azúcar', 'Granel kg', 'kg'],
    ];
    $insercionProducto = $conexion->prepare(
        'INSERT IGNORE INTO productos (clave, descripcion, corte, medida, azucar, presentacion, unidad)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    foreach ($productos as $producto) {
        $insercionProducto->execute($producto);
    }

    $almacenes = [
        ['Fresa fresca', 'Fruta recibida de productores, sin procesar'],
        ['Semi PT', 'Producto semiterminado que puede volver a proceso'],
        ['Congelado interno', 'Producto terminado congelado en planta (SQF)'],
        ['Congelado externo', 'Producto terminado en bodegas externas'],
    ];
    $insercionAlmacen = $conexion->prepare('INSERT IGNORE INTO almacenes (nombre, descripcion) VALUES (?, ?)');
    foreach ($almacenes as $almacen) {
        $insercionAlmacen->execute($almacen);
    }

    $ordenes = [
        ['PO-310', 'Cliente de ejemplo', 'FC12N', 30, 'cubetas', 'Abierta'],
        ['PO-305', 'Cliente de ejemplo', 'FREN', 20, 'cubetas', 'Abierta'],
        ['PO-999', 'Pedido cancelado de ejemplo', 'FPUR', 5, 'barriles', 'Cancelada'],
    ];
    $insercionOrden = $conexion->prepare(
        'INSERT IGNORE INTO ordenes_compra (clave, cliente, producto_clave, cantidad, unidad, estado)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    foreach ($ordenes as $orden) {
        $insercionOrden->execute($orden);
    }

    $cantidadMovimientos = (int) $conexion->query('SELECT COUNT(*) FROM movimientos')->fetchColumn();
    if ($cantidadMovimientos === 0) {
        $conexion->beginTransaction();
        $idOperador = (int) $conexion->query("SELECT id FROM usuarios WHERE nombre_usuario = 'operador'")->fetchColumn();
        $idsAlmacenes = [];
        foreach ($conexion->query('SELECT id, nombre FROM almacenes') as $almacen) {
            $idsAlmacenes[$almacen['nombre']] = (int) $almacen['id'];
        }
        $movimientosEjemplo = [
            ['T-001', 'FRESCA', 'recepcion', 1200, 'kg', null, 'Fresa fresca', 'NR-1450', null, '', '2026-12-01 07:30:00'],
            ['T-001', 'FRESCA', 'salida_produccion', 1200, 'kg', 'Fresa fresca', null, '', null, '', '2026-12-01 08:15:00'],
            ['T-090', 'FREN', 'maquila_iqf', 40, 'cubetas', null, 'Congelado interno', 'MAQ-22', null, '', '2026-12-01 08:15:00'],
            ['T-101', 'FDES', 'entrada_produccion', 1200, 'kg', null, 'Semi PT', '', null, '', '2026-12-01 11:40:00'],
            ['T-102', 'FC12N', 'maquila_iqf', 24, 'cubetas', null, 'Congelado interno', 'MAQ-23', null, '', '2026-12-01 11:40:00'],
            ['T-102', 'FC12N', 'detector_metales', 24, 'cubetas', 'Congelado interno', 'Congelado interno', '', null, '', '2026-12-01 13:00:00'],
            ['T-101', 'FDES', 'salida_produccion', 1200, 'kg', 'Semi PT', null, '', null, '', '2026-12-02 09:00:00'],
            ['T-102', 'FC12N', 'traspaso', 24, 'cubetas', 'Congelado interno', 'Congelado externo', '', null, '', '2026-12-02 10:30:00'],
            ['T-090', 'FREN', 'detector_metales', 20, 'cubetas', 'Congelado interno', 'Congelado interno', '', null, '', '2026-12-03 07:30:00'],
            ['T-090', 'FREN', 'traspaso', 20, 'cubetas', 'Congelado interno', 'Congelado externo', '', null, '', '2026-12-03 07:45:00'],
            ['T-090', 'FREN', 'embarque', 20, 'cubetas', 'Congelado externo', null, '', 'PO-305', '', '2026-12-03 08:05:00'],
        ];
        $saldos = [];
        $insercionMovimiento = $conexion->prepare(
            'INSERT IGNORE INTO movimientos
             (clave_idempotencia, tarima, producto_clave, tipo_movimiento, cantidad, unidad,
              almacen_origen_id, almacen_destino_id, referencia, po_folio, motivo,
              fecha_movimiento, fecha_proceso, saldo_origen_antes, saldo_origen_despues, saldo_destino_antes,
              saldo_destino_despues, usuario_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $guardarExistencia = $conexion->prepare(
            'INSERT INTO existencias (tarima, producto_clave, almacen_id, cantidad)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                 producto_clave = VALUES(producto_clave),
                 almacen_id = VALUES(almacen_id),
                 cantidad = VALUES(cantidad)'
        );
        $insertarProceso = $conexion->prepare(
            "INSERT INTO procesos_produccion (movimiento_salida_id) VALUES (?)"
        );
        $buscarProcesoPendiente = $conexion->prepare(
            "SELECT id, movimiento_salida_id
             FROM procesos_produccion
             WHERE estado = 'Pendiente'
             ORDER BY id
             LIMIT 1
             FOR UPDATE"
        );
        $consultaSalidaProceso = $conexion->prepare(
            'SELECT cantidad, unidad FROM movimientos WHERE id = ?'
        );
        $cerrarProceso = $conexion->prepare(
            "UPDATE procesos_produccion
             SET movimiento_entrada_id = ?, estado = 'Completado'
             WHERE id = ? AND estado = 'Pendiente'"
        );
        $vincularResultadoProceso = $conexion->prepare(
            'INSERT INTO resultados_produccion (proceso_id, movimiento_id) VALUES (?, ?)'
        );

        foreach ($movimientosEjemplo as $indice => $fila) {
            [$tarima, $producto, $tipo_movimiento, $cantidad, $unidad, $origen, $destino, $referencia, $folioPO, $motivo, $fechaMovimiento] = $fila;
            $idOrigen = $origen ? $idsAlmacenes[$origen] : null;
            $idDestino = $destino ? $idsAlmacenes[$destino] : null;
            $claveOrigen = $origen ? "{$tarima}|{$producto}|{$idOrigen}" : null;
            $claveDestino = $destino ? "{$tarima}|{$producto}|{$idDestino}" : null;
            $saldoOrigenAntes = $claveOrigen ? ($saldos[$claveOrigen] ?? 0) : null;
            $saldoDestinoAntes = $claveDestino ? ($saldos[$claveDestino] ?? 0) : null;
            $saldoOrigenDespues = $saldoOrigenAntes;
            $saldoDestinoDespues = $saldoDestinoAntes;
            if (in_array($tipo_movimiento, ['salida_produccion', 'embarque', 'traspaso'], true)) {
                $saldoOrigenDespues = $saldoOrigenAntes - $cantidad;
                $saldos[$claveOrigen] = $saldoOrigenDespues;
                $guardarExistencia->execute([$tarima, $producto, $idOrigen, $saldoOrigenDespues]);
            }
            if (in_array($tipo_movimiento, ['recepcion', 'maquila_iqf', 'entrada_produccion', 'traspaso'], true)) {
                $saldoDestinoDespues = $saldoDestinoAntes + $cantidad;
                $saldos[$claveDestino] = $saldoDestinoDespues;
                $guardarExistencia->execute([$tarima, $producto, $idDestino, $saldoDestinoDespues]);
            }
            if ($tipo_movimiento === 'detector_metales') {
                $saldoOrigenDespues = $saldoOrigenAntes;
                $saldoDestinoDespues = $saldoDestinoAntes;
            }
            $fechaProceso = in_array($tipo_movimiento, ['salida_produccion', 'entrada_produccion'], true) ? $fechaMovimiento : null;
            $insercionMovimiento->execute([
                'demo-' . ($indice + 1), $tarima, $producto, $tipo_movimiento, $cantidad, $unidad,
                $idOrigen, $idDestino, $referencia, $folioPO, $motivo, $fechaMovimiento, $fechaProceso,
                $saldoOrigenAntes, $saldoOrigenDespues, $saldoDestinoAntes, $saldoDestinoDespues, $idOperador,
            ]);
            $idMovimiento = (int) $conexion->lastInsertId();
            if ($tipo_movimiento === 'salida_produccion') {
                $insertarProceso->execute([$idMovimiento]);
            } elseif ($tipo_movimiento === 'entrada_produccion') {
                $buscarProcesoPendiente->execute();
                $proceso = $buscarProcesoPendiente->fetch();
                if (!$proceso) {
                    throw new RuntimeException('La entrada de producción de ejemplo no tiene una salida pendiente.');
                }
                $consultaSalidaProceso->execute([$proceso['movimiento_salida_id']]);
                $salida = $consultaSalidaProceso->fetch();
                if (
                    abs((float) $salida['cantidad'] - (float) $cantidad) >= 0.000001
                    || $salida['unidad'] !== $unidad
                ) {
                    throw new RuntimeException('Las cantidades de entrada y salida de producción de ejemplo no coinciden.');
                }
                $cerrarProceso->execute([$idMovimiento, $proceso['id']]);
                if ($cerrarProceso->rowCount() !== 1) {
                    throw new RuntimeException('No se pudo cerrar el proceso de producción de ejemplo.');
                }
                $vincularResultadoProceso->execute([(int) $proceso['id'], $idMovimiento]);
            }
        }
        $conexion->exec("UPDATE ordenes_compra SET estado = 'Surtida' WHERE clave = 'PO-305'");
        $conexion->commit();
    }

    $disparadores = [
        'movimientos_sin_actualizar' => "CREATE TRIGGER movimientos_sin_actualizar
            BEFORE UPDATE ON movimientos FOR EACH ROW
            BEGIN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Los movimientos son inmutables';
            END",
        'movimientos_sin_borrar' => "CREATE TRIGGER movimientos_sin_borrar
            BEFORE DELETE ON movimientos FOR EACH ROW
            BEGIN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Los movimientos no se pueden borrar';
            END",
        'ordenes_compra_sin_borrar' => "CREATE TRIGGER ordenes_compra_sin_borrar
            BEFORE DELETE ON ordenes_compra FOR EACH ROW
            BEGIN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Las órdenes de compra no se pueden borrar';
            END",
    ];
    $existeDisparador = $conexion->prepare(
        'SELECT COUNT(*) FROM information_schema.TRIGGERS
         WHERE TRIGGER_SCHEMA = DATABASE() AND TRIGGER_NAME = ?'
    );
    foreach ($disparadores as $nombre => $consultaSql) {
        $existeDisparador->execute([$nombre]);
        if ((int) $existeDisparador->fetchColumn() === 0) {
            $conexion->exec($consultaSql);
        }
    }

    echo "Base preparada. Accesos demo: operador, supervisor y gerencia (contraseña: nombre + 123).\n";
} catch (Throwable $error) {
    if (isset($conexion) && $conexion->inTransaction()) {
        $conexion->rollBack();
    }
    fwrite(STDERR, 'Error al preparar la base: ' . $error->getMessage() . PHP_EOL);
    exit(1);
}
