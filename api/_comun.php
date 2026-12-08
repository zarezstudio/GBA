<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';

function listar_existencias(): array
{
    $consultaSql = 'SELECT i.tarima, p.clave AS producto_clave, p.descripcion AS producto,
                   w.nombre AS almacen, i.cantidad, p.unidad
            FROM existencias i
            JOIN productos p ON p.clave = i.producto_clave
            JOIN almacenes w ON w.id = i.almacen_id
            WHERE i.cantidad > 0
            ORDER BY w.nombre, p.clave, i.tarima';
    return conexion_bd()->query($consultaSql)->fetchAll();
}

function listar_ordenes_usuario(array $usuario): array
{
    $consultaSql = "SELECT po.clave, po.cliente, po.producto_clave, p.descripcion AS producto,
                   po.cantidad, po.unidad, po.estado,
                   COALESCE(SUM(m.cantidad), 0) AS surtido
            FROM ordenes_compra po
            JOIN productos p ON p.clave = po.producto_clave
            LEFT JOIN movimientos m ON m.po_folio = po.clave AND m.tipo_movimiento = 'embarque'";
    if ($usuario['rol'] === 'operador') {
        $consultaSql .= " WHERE po.estado = 'Abierta'";
    } elseif ($usuario['rol'] === 'gerencia') {
        $consultaSql .= " WHERE po.estado != 'Cancelada'";
    }
    $consultaSql .= ' GROUP BY po.clave, po.cliente, po.producto_clave, p.descripcion, po.cantidad, po.unidad, po.estado ORDER BY po.clave';
    return conexion_bd()->query($consultaSql)->fetchAll();
}

function listar_movimientos(array $filtros = []): array
{
    $condiciones = [];
    $valores = [];
    if ($filtros['tarima'] ?? '') {
        $condiciones[] = 'm.tarima LIKE ?';
        $valores[] = '%' . $filtros['tarima'] . '%';
    }
    if ($filtros['producto_clave'] ?? '') {
        $condiciones[] = 'm.producto_clave = ?';
        $valores[] = $filtros['producto_clave'];
    }
    $condicionSql = $condiciones ? 'WHERE ' . implode(' AND ', $condiciones) : '';
    $consulta = conexion_bd()->prepare(
        "SELECT m.id, m.tarima, m.producto_clave, p.descripcion AS producto,
                m.tipo_movimiento, m.cantidad, m.unidad, origen.nombre AS almacen_origen,
                destino.nombre AS almacen_destino, m.referencia, m.po_folio,
                m.motivo, m.fecha_movimiento, m.fecha_captura, m.fecha_proceso,
                m.saldo_origen_antes, m.saldo_origen_despues, m.saldo_destino_antes,
                m.saldo_destino_despues, u.nombre_visible AS usuario_nombre
         FROM movimientos m
         JOIN productos p ON p.clave = m.producto_clave
         JOIN usuarios u ON u.id = m.usuario_id
         LEFT JOIN almacenes origen ON origen.id = m.almacen_origen_id
         LEFT JOIN almacenes destino ON destino.id = m.almacen_destino_id
         {$condicionSql}
         ORDER BY m.fecha_movimiento DESC, m.id DESC
         LIMIT 500"
    );
    $consulta->execute($valores);
    return $consulta->fetchAll();
}

function buscar_almacen_id(string $nombre): int
{
    $consulta = conexion_bd()->prepare('SELECT id FROM almacenes WHERE nombre = ? AND activo = 1');
    $consulta->execute([$nombre]);
    $id = $consulta->fetchColumn();
    if (!$id) {
        throw new DomainException("El almacén '{$nombre}' no existe o está inactivo.");
    }
    return (int) $id;
}

function saldo_bloqueado(PDO $conexion, string $tarima, string $claveProducto, int $almacenId): float
{
    $consulta = $conexion->prepare(
        'SELECT cantidad FROM existencias
         WHERE tarima = ? AND producto_clave = ? AND almacen_id = ? FOR UPDATE'
    );
    $consulta->execute([$tarima, $claveProducto, $almacenId]);
    $cantidad = $consulta->fetchColumn();
    return $cantidad === false ? 0.0 : (float) $cantidad;
}

function saldo_validado_detector(PDO $conexion, string $tarima, string $claveProducto, int $almacenId): float
{
    $consulta = $conexion->prepare(
        "SELECT tipo_movimiento, cantidad
         FROM movimientos
         WHERE tarima = ? AND producto_clave = ?
           AND (
               (tipo_movimiento = 'detector_metales' AND almacen_origen_id = ?)
               OR (tipo_movimiento IN ('salida_produccion', 'embarque', 'ajuste_salida', 'traspaso')
                   AND almacen_origen_id = ?)
           )
         ORDER BY id"
    );
    $consulta->execute([$tarima, $claveProducto, $almacenId, $almacenId]);
    $saldoValidado = 0.0;
    foreach ($consulta as $movimiento) {
        if ($movimiento['tipo_movimiento'] === 'detector_metales') {
            $saldoValidado += (float) $movimiento['cantidad'];
        } else {
            $saldoValidado = max(0, $saldoValidado - (float) $movimiento['cantidad']);
        }
    }
    return $saldoValidado;
}

function guardar_saldo(PDO $conexion, string $tarima, string $claveProducto, int $almacenId, float $cantidad): void
{
    $consulta = $conexion->prepare(
        'INSERT INTO existencias (tarima, producto_clave, almacen_id, cantidad)
         VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE cantidad = VALUES(cantidad)'
    );
    $consulta->execute([$tarima, $claveProducto, $almacenId, $cantidad]);
}

function siguiente_folio(PDO $conexion, string $tipo): string
{
    $definiciones = [
        'tarima' => [
            'prefijo' => 'T',
            'tabla' => 'movimientos',
            'columna' => 'tarima',
            'posicion' => 3,
            'patron' => '^T-[0-9]+$',
        ],
        'orden_compra' => [
            'prefijo' => 'PO',
            'tabla' => 'ordenes_compra',
            'columna' => 'clave',
            'posicion' => 4,
            'patron' => '^PO-[0-9]+$',
        ],
    ];
    if (!isset($definiciones[$tipo]) || !$conexion->inTransaction()) {
        throw new LogicException('La generación del folio requiere una transacción y un tipo válido.');
    }

    $definicion = $definiciones[$tipo];
    $insercion = $conexion->prepare(
        'INSERT IGNORE INTO secuencias_folios (tipo, ultimo_numero) VALUES (?, 0)'
    );
    $insercion->execute([$tipo]);
    $consultaSecuencia = $conexion->prepare(
        'SELECT ultimo_numero FROM secuencias_folios WHERE tipo = ? FOR UPDATE'
    );
    $consultaSecuencia->execute([$tipo]);
    $ultimoNumero = (int) $consultaSecuencia->fetchColumn();
    $maximoRegistrado = (int) $conexion->query(
        "SELECT COALESCE(MAX(CAST(SUBSTRING(`{$definicion['columna']}`, {$definicion['posicion']}) AS UNSIGNED)), 0)
         FROM `{$definicion['tabla']}`
         WHERE `{$definicion['columna']}` REGEXP '{$definicion['patron']}'"
    )->fetchColumn();
    $siguienteNumero = max($ultimoNumero, $maximoRegistrado) + 1;

    $actualizacion = $conexion->prepare(
        'UPDATE secuencias_folios SET ultimo_numero = ? WHERE tipo = ?'
    );
    $actualizacion->execute([$siguienteNumero, $tipo]);

    return sprintf('%s-%03d', $definicion['prefijo'], $siguienteNumero);
}

function crear_movimiento(array $usuarioActor, array $datos): array
{
    $tipo_movimiento = texto_escalar($datos, 'tipo_movimiento');
    $tiposMovimiento = [
        'recepcion', 'maquila_iqf', 'salida_produccion', 'entrada_produccion',
        'traspaso', 'embarque', 'detector_metales', 'ajuste_entrada', 'ajuste_salida',
    ];
    if (!in_array($tipo_movimiento, $tiposMovimiento, true)) {
        throw new InvalidArgumentException('Tipo de movimiento no válido.');
    }

    $tarima = strtoupper(texto_escalar($datos, 'tarima'));
    $tiposConTarimaAutomatica = ['recepcion', 'maquila_iqf', 'entrada_produccion'];
    $generarTarima = $tarima === '';
    $claveProducto = strtoupper(texto_escalar($datos, 'producto_clave'));
    $claveIdempotencia = texto_escalar($datos, 'clave_idempotencia');
    $cantidad = cantidad_positiva($datos['cantidad'] ?? null);
    $referencia = texto_escalar($datos, 'referencia');
    $motivo = texto_escalar($datos, 'motivo');
    $folioPO = strtoupper(texto_escalar($datos, 'po_folio')) ?: null;
    $nombreAlmacenOrigen = texto_escalar($datos, 'almacen_origen') ?: null;
    $nombreAlmacenDestino = texto_escalar($datos, 'almacen_destino') ?: null;

    if (
        ($generarTarima && !in_array($tipo_movimiento, $tiposConTarimaAutomatica, true))
        || strlen($tarima) > 40
        || $claveIdempotencia === ''
        || strlen($claveIdempotencia) > 100
    ) {
        throw new InvalidArgumentException('Indica una tarima válida y una llave de movimiento.');
    }
    $soloDestino = ['recepcion', 'maquila_iqf', 'entrada_produccion', 'ajuste_entrada'];
    $soloOrigen = ['salida_produccion', 'embarque', 'ajuste_salida'];
    if (in_array($tipo_movimiento, $soloDestino, true) && ($nombreAlmacenOrigen || !$nombreAlmacenDestino)) {
        throw new InvalidArgumentException('Este movimiento requiere un almacén destino.');
    }
    if (in_array($tipo_movimiento, $soloOrigen, true) && (!$nombreAlmacenOrigen || $nombreAlmacenDestino)) {
        throw new InvalidArgumentException('Este movimiento requiere un almacén origen.');
    }
    if ($tipo_movimiento === 'traspaso' && (!$nombreAlmacenOrigen || !$nombreAlmacenDestino || $nombreAlmacenOrigen === $nombreAlmacenDestino)) {
        throw new InvalidArgumentException('El traspaso requiere almacenes origen y destino distintos.');
    }
    if ($tipo_movimiento === 'detector_metales' && (!$nombreAlmacenOrigen || $nombreAlmacenOrigen !== $nombreAlmacenDestino)) {
        throw new InvalidArgumentException('El detector se registra en el mismo almacén de la tarima.');
    }
    if (in_array($tipo_movimiento, ['recepcion', 'maquila_iqf'], true) && $referencia === '') {
        throw new InvalidArgumentException('Indica la nota de recepción o referencia de maquila.');
    }
    if (str_starts_with($tipo_movimiento, 'ajuste_')) {
        if ($usuarioActor['rol'] !== 'supervisor') {
            throw new DomainException('Solo un supervisor puede registrar ajustes.');
        }
        if ($motivo === '') {
            throw new InvalidArgumentException('El ajuste requiere explicar el motivo.');
        }
    }
    if ($tipo_movimiento === 'embarque' && !$folioPO) {
        throw new InvalidArgumentException('La salida por embarque debe ligarse a una PO.');
    }

    $conexion = conexion_bd();
    try {
        $conexion->beginTransaction();
        $duplicado = $conexion->prepare('SELECT id, tarima FROM movimientos WHERE clave_idempotencia = ?');
        $duplicado->execute([$claveIdempotencia]);
        $movimientoExistente = $duplicado->fetch();
        if ($movimientoExistente) {
            $conexion->commit();
            return [
                'id' => (int) $movimientoExistente['id'],
                'tarima' => $movimientoExistente['tarima'],
                'duplicado' => true,
            ];
        }

        $consultaProducto = $conexion->prepare('SELECT clave, unidad FROM productos WHERE clave = ? AND activo = 1');
        $consultaProducto->execute([$claveProducto]);
        $producto = $consultaProducto->fetch();
        if (!$producto) {
            throw new DomainException('El producto seleccionado no existe o está inactivo.');
        }
        if (($datos['unidad'] ?? '') !== '' && $datos['unidad'] !== $producto['unidad']) {
            throw new DomainException('La unidad no coincide con la presentación del producto.');
        }
        $unidad = $producto['unidad'];
        if ($generarTarima) {
            $tarima = siguiente_folio($conexion, 'tarima');
        }
        $idAlmacenOrigen = $nombreAlmacenOrigen ? buscar_almacen_id($nombreAlmacenOrigen) : null;
        $idAlmacenDestino = $nombreAlmacenDestino ? buscar_almacen_id($nombreAlmacenDestino) : null;
        $idAlmacenInterno = null;
        $idAlmacenExterno = null;

        if ($tipo_movimiento === 'detector_metales') {
            $idAlmacenInterno = buscar_almacen_id('Congelado interno');
            if ($idAlmacenOrigen !== $idAlmacenInterno) {
                throw new DomainException('El detector de metales debe registrarse en Congelado interno.');
            }
        }
        if ($tipo_movimiento === 'embarque') {
            $idAlmacenExterno = buscar_almacen_id('Congelado externo');
            if ($idAlmacenOrigen !== $idAlmacenExterno) {
                throw new DomainException('El embarque solo puede salir de Congelado externo.');
            }
        }
        if ($idAlmacenDestino !== null) {
            $idAlmacenExterno ??= buscar_almacen_id('Congelado externo');
        }
        if ($idAlmacenDestino !== null && $idAlmacenDestino === $idAlmacenExterno) {
            if ($tipo_movimiento !== 'traspaso' && $tipo_movimiento !== 'ajuste_entrada') {
                throw new DomainException('El producto solo puede ingresar a Congelado externo mediante un traspaso autorizado.');
            }
            if ($tipo_movimiento === 'traspaso') {
                $idAlmacenInterno ??= buscar_almacen_id('Congelado interno');
                if ($idAlmacenOrigen !== $idAlmacenInterno) {
                    throw new DomainException('El traspaso a Congelado externo debe salir de Congelado interno.');
                }
                $cantidadValidada = saldo_validado_detector($conexion, $tarima, $claveProducto, $idAlmacenInterno);
                if ($cantidadValidada < $cantidad - 0.000001) {
                    throw new DomainException(
                        sprintf(
                            'El detector debe cubrir la cantidad a traspasar. Hay %s %s validadas y se intentan mover %s %s.',
                            number_format($cantidadValidada, 3, '.', ''),
                            $unidad,
                            number_format($cantidad, 3, '.', ''),
                            $unidad
                        )
                    );
                }
            }
        }

        $orden = null;
        if ($tipo_movimiento === 'embarque') {
            $consultaOrden = $conexion->prepare('SELECT * FROM ordenes_compra WHERE clave = ? FOR UPDATE');
            $consultaOrden->execute([$folioPO]);
            $orden = $consultaOrden->fetch();
            if (!$orden) {
                throw new DomainException('La orden de compra indicada no existe.');
            }
            if ($orden['estado'] !== 'Abierta') {
                throw new DomainException('La PO no está abierta; no se permiten nuevas salidas.');
            }
            if ($orden['producto_clave'] !== $claveProducto || $orden['unidad'] !== $unidad) {
                throw new DomainException('El producto o unidad no coincide con la PO.');
            }
            $consultaSurtido = $conexion->prepare(
                "SELECT COALESCE(SUM(cantidad), 0) FROM movimientos WHERE po_folio = ? AND tipo_movimiento = 'embarque'"
            );
            $consultaSurtido->execute([$folioPO]);
            $cantidadPendiente = round((float) $orden['cantidad'] - (float) $consultaSurtido->fetchColumn(), 3);
            if ($cantidadPendiente <= 0) {
                throw new DomainException('La PO ya no tiene saldo pendiente para embarcar.');
            }
            if (abs($cantidad - $cantidadPendiente) > 0.000001) {
                throw new DomainException(
                    sprintf(
                        'El embarque debe cubrir el saldo pendiente completo de la PO: %s %s.',
                        number_format($cantidadPendiente, 3, '.', ''),
                        $orden['unidad']
                    )
                );
            }
        }

        $saldoOrigenAntes = $idAlmacenOrigen ? saldo_bloqueado($conexion, $tarima, $claveProducto, $idAlmacenOrigen) : null;
        $saldoDestinoAntes = $idAlmacenDestino ? saldo_bloqueado($conexion, $tarima, $claveProducto, $idAlmacenDestino) : null;
        $saldoOrigenDespues = $saldoOrigenAntes;
        $saldoDestinoDespues = $saldoDestinoAntes;
        $descuentaExistencia = in_array($tipo_movimiento, ['salida_produccion', 'embarque', 'ajuste_salida', 'traspaso'], true);
        $agregaExistencia = in_array($tipo_movimiento, ['recepcion', 'maquila_iqf', 'entrada_produccion', 'ajuste_entrada', 'traspaso'], true);

        if (($descuentaExistencia || $tipo_movimiento === 'detector_metales') && $saldoOrigenAntes < $cantidad - 0.000001) {
            throw new DomainException(
                sprintf('Existencia insuficiente en %s: hay %s %s en la tarima %s.', $nombreAlmacenOrigen, $saldoOrigenAntes, $unidad, $tarima)
            );
        }
        if ($descuentaExistencia) {
            $saldoOrigenDespues = max(0, $saldoOrigenAntes - $cantidad);
            guardar_saldo($conexion, $tarima, $claveProducto, $idAlmacenOrigen, $saldoOrigenDespues);
        }
        if ($agregaExistencia) {
            $saldoDestinoDespues = $saldoDestinoAntes + $cantidad;
            guardar_saldo($conexion, $tarima, $claveProducto, $idAlmacenDestino, $saldoDestinoDespues);
        }
        if ($tipo_movimiento === 'detector_metales') {
            $saldoOrigenDespues = $saldoOrigenAntes;
            $saldoDestinoDespues = $saldoDestinoAntes;
        }

        $fechaMovimiento = new DateTimeImmutable('now', new DateTimeZone('America/Mexico_City'));
        $fechaMovimientoTexto = $fechaMovimiento->format('Y-m-d H:i:s');
        $fechaProceso = in_array($tipo_movimiento, ['salida_produccion', 'entrada_produccion'], true)
            ? $fechaMovimientoTexto
            : null;
        $insercionMovimiento = $conexion->prepare(
            'INSERT INTO movimientos
             (clave_idempotencia, tarima, producto_clave, tipo_movimiento, cantidad, unidad,
              almacen_origen_id, almacen_destino_id, referencia, po_folio, motivo,
              fecha_movimiento, fecha_proceso, saldo_origen_antes, saldo_origen_despues, saldo_destino_antes,
              saldo_destino_despues, usuario_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $insercionMovimiento->execute([
            $claveIdempotencia, $tarima, $claveProducto, $tipo_movimiento, $cantidad, $unidad,
            $idAlmacenOrigen, $idAlmacenDestino, $referencia, $folioPO, $motivo, $fechaMovimientoTexto, $fechaProceso,
            $saldoOrigenAntes, $saldoOrigenDespues, $saldoDestinoAntes, $saldoDestinoDespues, $usuarioActor['id'],
        ]);
        $idMovimiento = (int) $conexion->lastInsertId();

        if ($orden) {
            $consultaSurtido->execute([$folioPO]);
            if ((float) $consultaSurtido->fetchColumn() >= (float) $orden['cantidad'] - 0.000001) {
                $actualizacionOrden = $conexion->prepare("UPDATE ordenes_compra SET estado = 'Surtida' WHERE clave = ?");
                $actualizacionOrden->execute([$folioPO]);
            }
        }

        $conexion->commit();
        return ['id' => $idMovimiento, 'tarima' => $tarima, 'duplicado' => false];
    } catch (PDOException $error) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        if ($error->getCode() === '23000') {
            $duplicado = $conexion->prepare('SELECT id, tarima FROM movimientos WHERE clave_idempotencia = ?');
            $duplicado->execute([$claveIdempotencia]);
            $movimientoExistente = $duplicado->fetch();
            if ($movimientoExistente) {
                return [
                    'id' => (int) $movimientoExistente['id'],
                    'tarima' => $movimientoExistente['tarima'],
                    'duplicado' => true,
                ];
            }
        }
        throw $error;
    } catch (Throwable $error) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        throw $error;
    }
}
