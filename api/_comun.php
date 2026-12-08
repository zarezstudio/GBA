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

function listar_tarimas_disponibles(string $nombreAlmacen, bool $permitirDuplicadas = false): array
{
    $idAlmacen = buscar_almacen_id($nombreAlmacen);
    $consulta = conexion_bd()->prepare(
        'SELECT i.tarima, p.clave AS producto_clave, p.descripcion AS producto,
                w.nombre AS almacen, i.cantidad, p.unidad,
                (SELECT COUNT(*) FROM existencias ubicacion
                 WHERE ubicacion.tarima = i.tarima AND ubicacion.cantidad > 0) AS ubicaciones_activas
         FROM existencias i
         JOIN productos p ON p.clave = i.producto_clave
         JOIN almacenes w ON w.id = i.almacen_id
         WHERE i.almacen_id = ? AND i.cantidad > 0
         ORDER BY i.tarima'
    );
    $consulta->execute([$idAlmacen]);
    $tarimas = $consulta->fetchAll();
    foreach ($tarimas as $tarima) {
        if (!$permitirDuplicadas && (int) $tarima['ubicaciones_activas'] !== 1) {
            throw new DomainException(
                "La tarima {$tarima['tarima']} tiene existencias activas en más de un registro. Corrige el inventario antes de moverla."
            );
        }
    }
    return array_map(static function (array $tarima): array {
        $tarima['ubicaciones_activas'] = (int) $tarima['ubicaciones_activas'];
        return $tarima;
    }, $tarimas);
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

function etapa_producto(string $claveProducto): string
{
    return match ($claveProducto) {
        'FRESCA' => 'materia_prima',
        'FDES' => 'semi_pt',
        default => 'terminado',
    };
}

function validar_ruta_producto(string $tipo, string $claveProducto, string $origen, string $destino): void
{
    $etapa = etapa_producto($claveProducto);
    if ($tipo === 'recepcion' && ($etapa !== 'materia_prima' || $destino !== 'Fresa fresca')) {
        throw new DomainException('Recepción solo admite FRESCA en Fresa fresca. El producto congelado de maquila usa Entrada maquila IQF.');
    }
    if ($tipo === 'maquila_iqf' && ($etapa !== 'terminado' || $destino !== 'Congelado interno')) {
        throw new DomainException('Maquila IQF recibe producto terminado en Congelado interno; no materia prima ni Semi PT.');
    }
    if ($tipo === 'entrada_produccion') {
        $destinoEsperado = match ($etapa) {
            'semi_pt' => 'Semi PT',
            'terminado' => 'Congelado interno',
            default => '',
        };
        if ($destinoEsperado === '' || $destino !== $destinoEsperado) {
            throw new DomainException('Salida de producción: FDES va a Semi PT; el producto terminado va a Congelado interno. FRESCA no puede ser producto resultante.');
        }
    }
    if ($tipo === 'salida_produccion') {
        $origenEsperado = match ($etapa) {
            'materia_prima' => 'Fresa fresca',
            'semi_pt' => 'Semi PT',
            default => 'Congelado interno',
        };
        if ($origen !== $origenEsperado) {
            throw new DomainException("El producto {$claveProducto} debe salir de {$origenEsperado} para ir a producción.");
        }
    }
    if ($tipo === 'detector_metales' && ($etapa !== 'terminado' || $origen !== 'Congelado interno')) {
        throw new DomainException('El detector de metales solo aplica al producto terminado en Congelado interno.');
    }
    if ($tipo === 'embarque' && $origen !== 'Congelado externo') {
        throw new DomainException('El embarque solo puede salir de Congelado externo.');
    }
    if ($tipo === 'traspaso' && $destino === 'Congelado externo'
        && ($etapa !== 'terminado' || $origen !== 'Congelado interno')) {
        throw new DomainException('Solo el producto terminado puede pasar de Congelado interno a Congelado externo.');
    }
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

function validar_ubicacion_tarima(
    PDO $conexion,
    string $tarima,
    string $claveProducto,
    int $almacenEsperado,
    bool $permitirDuplicadas = false
): void
{
    $consulta = $conexion->prepare(
        'SELECT producto_clave, almacen_id
         FROM existencias
         WHERE tarima = ? AND cantidad > 0
         FOR UPDATE'
    );
    $consulta->execute([$tarima]);
    $ubicaciones = $consulta->fetchAll();
    if (count($ubicaciones) > 1 && !$permitirDuplicadas) {
        throw new DomainException(
            "La tarima {$tarima} tiene existencias activas duplicadas. Corrige el inventario antes de moverla."
        );
    }
    if (count($ubicaciones) > 1 && $permitirDuplicadas) {
        foreach ($ubicaciones as $ubicacion) {
            if (
                $ubicacion['producto_clave'] === $claveProducto
                && (int) $ubicacion['almacen_id'] === $almacenEsperado
            ) {
                return;
            }
        }
        throw new DomainException('Selecciona el producto y almacén que corresponden al saldo que se ajustará.');
    }
    if ($ubicaciones && (
        $ubicaciones[0]['producto_clave'] !== $claveProducto
        || (int) $ubicaciones[0]['almacen_id'] !== $almacenEsperado
    )) {
        $almacenActual = buscar_nombre_almacen((int) $ubicaciones[0]['almacen_id']);
        throw new DomainException(
            "La tarima {$tarima} contiene {$ubicaciones[0]['producto_clave']} y está en {$almacenActual}; selecciona su ubicación y producto actuales."
        );
    }
}

function buscar_nombre_almacen(int $id): string
{
    $consulta = conexion_bd()->prepare('SELECT nombre FROM almacenes WHERE id = ?');
    $consulta->execute([$id]);
    $nombre = $consulta->fetchColumn();
    return $nombre === false ? 'un almacén desconocido' : (string) $nombre;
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
         ON DUPLICATE KEY UPDATE
             producto_clave = VALUES(producto_clave),
             almacen_id = VALUES(almacen_id),
             cantidad = VALUES(cantidad)'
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

function validar_proceso_produccion(
    PDO $conexion,
    int $procesoId,
    float $cantidadSalida,
    string $unidadSalida,
    bool $diferenciaDeclarada,
    string $motivo,
    bool $bloquear = false
): array {
    $consulta = $conexion->prepare(
        'SELECT pp.id, pp.estado, salida.cantidad AS cantidad_entrada, salida.unidad AS unidad_entrada
         FROM procesos_produccion pp
         JOIN movimientos salida ON salida.id = pp.movimiento_salida_id
         WHERE pp.id = ?' . ($bloquear ? ' FOR UPDATE' : '')
    );
    $consulta->execute([$procesoId]);
    $proceso = $consulta->fetch();
    if (!$proceso || $proceso['estado'] !== 'Pendiente') {
        throw new DomainException('Selecciona una salida a producción pendiente y aún no cerrada.');
    }

    $unidadesIguales = $proceso['unidad_entrada'] === $unidadSalida;
    $cantidadesIguales = abs((float) $proceso['cantidad_entrada'] - $cantidadSalida) < 0.000001;
    if ($unidadesIguales && $cantidadesIguales) {
        if ($diferenciaDeclarada) {
            throw new DomainException('La cantidad coincide; desactiva la declaración de diferencia.');
        }
    } elseif (!$diferenciaDeclarada || trim($motivo) === '') {
        $unidadEntrada = $proceso['unidad_entrada'];
        $cantidadEntrada = number_format((float) $proceso['cantidad_entrada'], 3, '.', '');
        throw new DomainException(
            "La salida no coincide con la entrada ({$cantidadEntrada} {$unidadEntrada}). Declara la merma o equivalencia y explica el motivo."
        );
    }
    if (mb_strlen($motivo, 'UTF-8') > 500) {
        throw new InvalidArgumentException('La explicación de merma o equivalencia no puede exceder 500 caracteres.');
    }
    return $proceso;
}

function proceso_por_movimiento(PDO $conexion, int $movimientoId): ?int
{
    $consulta = $conexion->prepare(
        'SELECT id FROM procesos_produccion
         WHERE movimiento_salida_id = ? OR movimiento_entrada_id = ?
         ORDER BY id DESC LIMIT 1'
    );
    $consulta->execute([$movimientoId, $movimientoId]);
    $id = $consulta->fetchColumn();
    return $id === false ? null : (int) $id;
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
    $procesoId = filter_var($datos['proceso_produccion_id'] ?? null, FILTER_VALIDATE_INT);
    $diferenciaProduccion = filter_var(
        $datos['produccion_con_diferencia'] ?? false,
        FILTER_VALIDATE_BOOLEAN,
        FILTER_NULL_ON_FAILURE
    );
    if ($diferenciaProduccion === null) {
        throw new InvalidArgumentException('La declaración de diferencia de producción no es válida.');
    }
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
    if ($tipo_movimiento === 'entrada_produccion' && (!$procesoId || $procesoId < 1)) {
        throw new InvalidArgumentException('La entrada de producción debe ligarse a una salida a producción pendiente.');
    }
    if ($tipo_movimiento !== 'entrada_produccion' && ($procesoId || $diferenciaProduccion)) {
        throw new InvalidArgumentException('El vínculo y la diferencia de producción solo aplican a una entrada de producción.');
    }

    $conexion = conexion_bd();
    try {
        $conexion->beginTransaction();
        $duplicado = $conexion->prepare('SELECT id, tarima FROM movimientos WHERE clave_idempotencia = ?');
        $duplicado->execute([$claveIdempotencia]);
        $movimientoExistente = $duplicado->fetch();
        if ($movimientoExistente) {
            $procesoExistente = proceso_por_movimiento($conexion, (int) $movimientoExistente['id']);
            $conexion->commit();
            return [
                'id' => (int) $movimientoExistente['id'],
                'tarima' => $movimientoExistente['tarima'],
                'proceso_id' => $procesoExistente,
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
        $procesoProduccion = null;
        if ($tipo_movimiento === 'entrada_produccion') {
            $procesoProduccion = validar_proceso_produccion(
                $conexion,
                (int) $procesoId,
                $cantidad,
                $unidad,
                $diferenciaProduccion,
                $motivo,
                true
            );
        }
        if ($generarTarima) {
            $tarima = siguiente_folio($conexion, 'tarima');
        }
        $idAlmacenOrigen = $nombreAlmacenOrigen ? buscar_almacen_id($nombreAlmacenOrigen) : null;
        $idAlmacenDestino = $nombreAlmacenDestino ? buscar_almacen_id($nombreAlmacenDestino) : null;
        validar_ruta_producto(
            $tipo_movimiento,
            $claveProducto,
            $nombreAlmacenOrigen ?? '',
            $nombreAlmacenDestino ?? ''
        );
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
        $almacenEsperado = $idAlmacenOrigen ?? $idAlmacenDestino;
        if ($almacenEsperado !== null) {
            validar_ubicacion_tarima(
                $conexion,
                $tarima,
                $claveProducto,
                $almacenEsperado,
                $tipo_movimiento === 'ajuste_salida' && $usuarioActor['rol'] === 'supervisor'
            );
        }
        if ($idAlmacenDestino !== null && $idAlmacenDestino === $idAlmacenExterno) {
            if (etapa_producto($claveProducto) !== 'terminado') {
                throw new DomainException('Congelado externo solo recibe producto terminado.');
            }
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

        if (
            $tipo_movimiento === 'salida_produccion'
            && abs((float) $saldoOrigenAntes - $cantidad) > 0.000001
        ) {
            throw new DomainException(
                sprintf(
                    'La salida a producción debe incluir toda la existencia de la tarima: hay %s %s disponibles.',
                    number_format((float) $saldoOrigenAntes, 3, '.', ''),
                    $unidad
                )
            );
        }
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
        $procesoResultado = null;
        if ($tipo_movimiento === 'salida_produccion') {
            $crearProceso = $conexion->prepare(
                "INSERT INTO procesos_produccion (movimiento_salida_id) VALUES (?)"
            );
            $crearProceso->execute([$idMovimiento]);
            $procesoResultado = (int) $conexion->lastInsertId();
        } elseif ($tipo_movimiento === 'entrada_produccion') {
            $estadoProceso = $diferenciaProduccion ? 'Diferencia' : 'Completado';
            $cerrarProceso = $conexion->prepare(
                'UPDATE procesos_produccion
                 SET movimiento_entrada_id = ?, estado = ?
                 WHERE id = ? AND estado = \'Pendiente\''
            );
            $cerrarProceso->execute([$idMovimiento, $estadoProceso, (int) $procesoId]);
            if ($cerrarProceso->rowCount() !== 1) {
                throw new DomainException('Otra captura ya cerró este proceso; actualiza y vuelve a seleccionar la salida pendiente.');
            }
            $procesoResultado = (int) $procesoId;
        }

        if ($orden) {
            $consultaSurtido->execute([$folioPO]);
            if ((float) $consultaSurtido->fetchColumn() >= (float) $orden['cantidad'] - 0.000001) {
                $actualizacionOrden = $conexion->prepare("UPDATE ordenes_compra SET estado = 'Surtida' WHERE clave = ?");
                $actualizacionOrden->execute([$folioPO]);
            }
        }

        $conexion->commit();
        return [
            'id' => $idMovimiento,
            'tarima' => $tarima,
            'proceso_id' => $procesoResultado,
            'duplicado' => false,
        ];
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
                    'proceso_id' => proceso_por_movimiento($conexion, (int) $movimientoExistente['id']),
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
