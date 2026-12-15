<?php
declare(strict_types=1);

require_once __DIR__ . '/config/bootstrap.php';

function exportar_xlsx(string $nombreArchivo, array $encabezados, array $filas): never
{
    if (!class_exists(ZipArchive::class)) {
        responder_json(['error' => 'La exportación XLSX requiere habilitar la extensión PHP zip.'], 501);
    }

    $archivoTemporal = tempnam(sys_get_temp_dir(), 'gba-xlsx-');
    if ($archivoTemporal === false) {
        throw new RuntimeException('No se pudo preparar el archivo XLSX.');
    }

    $zip = new ZipArchive();
    $resultado = $zip->open($archivoTemporal, ZipArchive::CREATE | ZipArchive::OVERWRITE);
    if ($resultado !== true) {
        unlink($archivoTemporal);
        throw new RuntimeException('No se pudo crear el archivo XLSX.');
    }

    $filasHoja = array_merge([$encabezados], $filas);
    $contenidoFilas = [];
    foreach ($filasHoja as $indiceFila => $fila) {
        $celdas = [];
        foreach (array_values($fila) as $indiceColumna => $valor) {
            $referencia = numero_columna_excel($indiceColumna + 1) . ($indiceFila + 1);
            if (is_int($valor) || (is_float($valor) && is_finite($valor))) {
                $celdas[] = sprintf(
                    '<c r="%s"><v>%.15g</v></c>',
                    $referencia,
                    $valor
                );
                continue;
            }

            $texto = $valor === null ? '' : (string) $valor;
            $texto = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $texto) ?? '';
            $texto = htmlspecialchars($texto, ENT_QUOTES | ENT_XML1, 'UTF-8');
            $celdas[] = sprintf(
                '<c r="%s" t="inlineStr"><is><t xml:space="preserve">%s</t></is></c>',
                $referencia,
                $texto
            );
        }
        $contenidoFilas[] = sprintf(
            '<row r="%d">%s</row>',
            $indiceFila + 1,
            implode('', $celdas)
        );
    }

    $archivos = [
        '[Content_Types].xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '</Types>',
        '_rels/.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>',
        'xl/workbook.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="Reporte" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>',
        'xl/_rels/workbook.xml.rels' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '</Relationships>',
        'xl/worksheets/sheet1.xml' => '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            . implode('', $contenidoFilas)
            . '</sheetData></worksheet>',
    ];

    foreach ($archivos as $ruta => $contenido) {
        if (!$zip->addFromString($ruta, $contenido)) {
            $zip->close();
            unlink($archivoTemporal);
            throw new RuntimeException('No se pudo escribir el archivo XLSX.');
        }
    }
    if (!$zip->close()) {
        unlink($archivoTemporal);
        throw new RuntimeException('No se pudo finalizar el archivo XLSX.');
    }

    $nombreArchivo = basename($nombreArchivo);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $nombreArchivo . '"');
    header('Content-Length: ' . filesize($archivoTemporal));
    readfile($archivoTemporal);
    unlink($archivoTemporal);
    exit;
}

function numero_columna_excel(int $numero): string
{
    $columna = '';
    while ($numero > 0) {
        $resto = ($numero - 1) % 26;
        $columna = chr(65 + $resto) . $columna;
        $numero = intdiv($numero - 1, 26);
    }
    return $columna;
}

function listar_existencias(array $filtros = []): array
{
    $condiciones = ['i.cantidad > 0'];
    $valores = [];
    if ($filtros['busqueda'] ?? '') {
        $condiciones[] = 'LOCATE(LOWER(?), LOWER(CONCAT_WS(\' \', i.tarima, p.clave, p.descripcion))) > 0';
        $valores[] = $filtros['busqueda'];
    }
    if ($filtros['almacen'] ?? '') {
        $condiciones[] = 'w.nombre = ?';
        $valores[] = $filtros['almacen'];
    }
    if ($filtros['producto_clave'] ?? '') {
        $condiciones[] = 'p.clave = ?';
        $valores[] = $filtros['producto_clave'];
    }
    $consulta = conexion_bd()->prepare(
        'SELECT i.tarima, p.clave AS producto_clave, p.descripcion AS producto,
                w.nombre AS almacen, i.cantidad, p.unidad
         FROM existencias i
         JOIN productos p ON p.clave = i.producto_clave
         JOIN almacenes w ON w.id = i.almacen_id
         WHERE ' . implode(' AND ', $condiciones) . '
         ORDER BY w.nombre, p.clave, i.tarima'
    );
    $consulta->execute($valores);
    return $consulta->fetchAll();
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
    if ($filtros['tipo_movimiento'] ?? '') {
        $condiciones[] = 'm.tipo_movimiento = ?';
        $valores[] = $filtros['tipo_movimiento'];
    }
    if ($filtros['almacen'] ?? '') {
        $condiciones[] = '(origen.nombre = ? OR destino.nombre = ?)';
        $valores[] = $filtros['almacen'];
        $valores[] = $filtros['almacen'];
    }
    foreach (['desde', 'hasta'] as $campoFecha) {
        $fecha = $filtros[$campoFecha] ?? '';
        if ($fecha === '') {
            continue;
        }
        $fechaValida = DateTimeImmutable::createFromFormat('!Y-m-d', $fecha);
        if (!$fechaValida || $fechaValida->format('Y-m-d') !== $fecha) {
            throw new InvalidArgumentException("La fecha '{$campoFecha}' no es válida.");
        }
        if ($campoFecha === 'desde') {
            $condiciones[] = 'm.fecha_movimiento >= ?';
            $valores[] = $fecha . ' 00:00:00';
        } else {
            $condiciones[] = 'm.fecha_movimiento < DATE_ADD(?, INTERVAL 1 DAY)';
            $valores[] = $fecha . ' 00:00:00';
        }
    }
    $condicionSql = $condiciones ? 'WHERE ' . implode(' AND ', $condiciones) : '';
    $consulta = conexion_bd()->prepare(
        "SELECT m.id, m.tarima, m.producto_clave, p.descripcion AS producto,
                m.tipo_movimiento, m.cantidad, m.unidad, origen.nombre AS almacen_origen,
                destino.nombre AS almacen_destino, m.referencia, m.po_folio,
                m.motivo, m.fecha_movimiento, m.fecha_captura, m.fecha_proceso,
                m.saldo_origen_antes, m.saldo_origen_despues, m.saldo_destino_antes,
                m.saldo_destino_despues, u.nombre_visible AS usuario_nombre,
                rp.kilogramos_ocupados, pp.diferencia_kg
         FROM movimientos m
         JOIN productos p ON p.clave = m.producto_clave
         JOIN usuarios u ON u.id = m.usuario_id
         LEFT JOIN almacenes origen ON origen.id = m.almacen_origen_id
         LEFT JOIN almacenes destino ON destino.id = m.almacen_destino_id
         LEFT JOIN resultados_produccion rp ON rp.movimiento_id = m.id
         LEFT JOIN procesos_produccion pp ON pp.id = rp.proceso_id
         {$condicionSql}
         ORDER BY m.fecha_movimiento DESC, m.id DESC
         LIMIT 10000"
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
        'SELECT proceso_id FROM resultados_produccion WHERE movimiento_id = ?
         UNION
         SELECT id FROM procesos_produccion
         WHERE movimiento_salida_id = ? OR movimiento_entrada_id = ?
         LIMIT 1'
    );
    $consulta->execute([$movimientoId, $movimientoId, $movimientoId]);
    $id = $consulta->fetchColumn();
    return $id === false ? null : (int) $id;
}

function secuencia_linea_automatizacion(string $flujoId): array
{
    $secuencias = [
        'recepcion_produccion' => [['recepcion'], ['salida_produccion'], ['entrada_produccion']],
        'maquila_produccion' => [['maquila_iqf'], ['salida_produccion'], ['entrada_produccion']],
        'semi_pt_producto' => [['salida_produccion'], ['entrada_produccion']],
        'calidad_almacen_externo' => [['detector_metales'], ['traspaso']],
    ];
    if (!isset($secuencias[$flujoId])) {
        throw new InvalidArgumentException('El proceso guiado no es válido.');
    }
    return $secuencias[$flujoId];
}

function normalizar_linea_automatizacion(array $linea): array
{
    $ejecuciones = json_decode((string) $linea['ejecuciones_json'], true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($ejecuciones)) {
        throw new UnexpectedValueException('El avance guardado de la línea no es válido.');
    }
    return [
        'id' => (int) $linea['id'],
        'flujo_id' => $linea['flujo_id'],
        'estado' => $linea['estado'],
        'paso_actual' => (int) $linea['paso_actual'],
        'tarima_actual' => $linea['tarima_actual'],
        'producto_actual' => $linea['producto_actual'],
        'proceso_produccion_id' => $linea['proceso_produccion_id'] === null
            ? null
            : (int) $linea['proceso_produccion_id'],
        'ejecuciones' => $ejecuciones,
        'fecha_creacion' => $linea['fecha_creacion'],
        'fecha_actualizacion' => $linea['fecha_actualizacion'],
    ];
}

function obtener_linea_automatizacion(
    PDO $conexion,
    int $lineaId,
    int $usuarioId,
    bool $bloquear = false
): ?array {
    $consulta = $conexion->prepare(
        'SELECT * FROM lineas_automatizacion WHERE id = ? AND usuario_id = ?'
        . ($bloquear ? ' FOR UPDATE' : '')
    );
    $consulta->execute([$lineaId, $usuarioId]);
    $linea = $consulta->fetch();
    return $linea ?: null;
}

function obtener_linea_por_movimiento(PDO $conexion, int $movimientoId, int $usuarioId): ?array
{
    $consulta = $conexion->prepare(
        'SELECT * FROM lineas_automatizacion WHERE usuario_id = ? ORDER BY id DESC'
    );
    $consulta->execute([$usuarioId]);
    foreach ($consulta->fetchAll() as $linea) {
        $ejecuciones = json_decode((string) $linea['ejecuciones_json'], true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($ejecuciones)) {
            throw new UnexpectedValueException('El avance guardado de la línea no es válido.');
        }
        foreach ($ejecuciones as $ejecucion) {
            if (is_array($ejecucion) && (int) ($ejecucion['movimiento_id'] ?? 0) === $movimientoId) {
                return $linea;
            }
        }
    }
    return null;
}

function crear_linea_desde_primer_paso(
    PDO $conexion,
    int $usuarioId,
    string $flujoId,
    int $movimientoId,
    string $tipoMovimiento,
    string $tarima,
    string $producto,
    ?int $procesoId
): array {
    $secuencia = secuencia_linea_automatizacion($flujoId);
    if (!in_array($tipoMovimiento, $secuencia[0] ?? [], true)) {
        throw new DomainException('El movimiento no corresponde al primer paso de esta línea.');
    }
    $ejecuciones = json_encode([[
        'tipo' => $tipoMovimiento,
        'tarima' => $tarima,
        'producto' => $producto,
        'camino' => '',
        'movimiento_id' => $movimientoId,
    ]], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $insertar = $conexion->prepare(
        "INSERT INTO lineas_automatizacion
         (usuario_id, flujo_id, estado, paso_actual, tarima_actual, producto_actual,
          proceso_produccion_id, ejecuciones_json)
         VALUES (?, ?, 'En proceso', 1, ?, ?, ?, ?)"
    );
    $insertar->execute([$usuarioId, $flujoId, $tarima, $producto, $procesoId, $ejecuciones]);
    $linea = obtener_linea_automatizacion($conexion, (int) $conexion->lastInsertId(), $usuarioId);
    if (!$linea) {
        throw new RuntimeException('No se pudo recuperar la línea recién guardada.');
    }
    return normalizar_linea_automatizacion($linea);
}

function validar_paso_linea_automatizacion(
    array $linea,
    int $paso,
    string $tipoMovimiento,
    string $camino
): void {
    $secuencia = secuencia_linea_automatizacion($linea['flujo_id']);
    $pasoActual = (int) $linea['paso_actual'];
    if ($linea['estado'] !== 'En proceso' || $paso !== $pasoActual) {
        throw new DomainException('La línea cambió o está en pausa. Retómala y vuelve a intentar.');
    }
    $tiposPermitidos = $secuencia[$pasoActual] ?? [];
    if (!in_array($tipoMovimiento, $tiposPermitidos, true)) {
        throw new DomainException('El movimiento no corresponde al paso actual de esta línea.');
    }
    $requiereCamino = in_array($linea['flujo_id'], ['recepcion_produccion', 'maquila_produccion'], true)
        && $pasoActual === 2;
    if ($requiereCamino && !in_array($camino, ['Camino A', 'Camino B'], true)) {
        throw new InvalidArgumentException('Elige Camino A o Camino B antes de registrar el resultado.');
    }
    if (!$requiereCamino && $camino !== '') {
        throw new InvalidArgumentException('La selección de camino no corresponde a este paso.');
    }
}

function avanzar_linea_automatizacion(
    PDO $conexion,
    array $linea,
    int $paso,
    int $movimientoId,
    string $tipoMovimiento,
    string $tarima,
    string $producto,
    string $camino,
    ?int $procesoId
): array {
    $ejecuciones = json_decode((string) $linea['ejecuciones_json'], true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($ejecuciones)) {
        throw new UnexpectedValueException('El avance guardado de la línea no es válido.');
    }
    $ejecuciones[] = [
        'tipo' => $tipoMovimiento,
        'tarima' => $tarima,
        'producto' => $producto,
        'camino' => $camino,
        'movimiento_id' => $movimientoId,
    ];
    $pasoSiguiente = $paso + 1;
    $estado = $pasoSiguiente >= count(secuencia_linea_automatizacion($linea['flujo_id']))
        ? 'Completada'
        : 'En proceso';
    $procesoActual = $linea['proceso_produccion_id'];
    if ($tipoMovimiento === 'salida_produccion') {
        $procesoActual = $procesoId;
    } elseif ($tipoMovimiento === 'entrada_produccion') {
        $procesoActual = null;
    }

    $actualizar = $conexion->prepare(
        'UPDATE lineas_automatizacion
         SET paso_actual = ?, estado = ?, tarima_actual = ?, producto_actual = ?,
             proceso_produccion_id = ?, ejecuciones_json = ?
         WHERE id = ? AND usuario_id = ? AND estado = \'En proceso\' AND paso_actual = ?'
    );
    $actualizar->execute([
        $pasoSiguiente,
        $estado,
        $tarima,
        $producto,
        $procesoActual,
        json_encode($ejecuciones, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        (int) $linea['id'],
        (int) $linea['usuario_id'],
        $paso,
    ]);
    if ($actualizar->rowCount() !== 1) {
        throw new DomainException('No se pudo guardar el avance de la línea. Retómala y vuelve a intentar.');
    }
    $lineaActualizada = obtener_linea_automatizacion(
        $conexion,
        (int) $linea['id'],
        (int) $linea['usuario_id']
    );
    if (!$lineaActualizada) {
        throw new RuntimeException('No se pudo recuperar el avance de la línea.');
    }
    return normalizar_linea_automatizacion($lineaActualizada);
}

function crear_resultados_produccion(array $usuarioActor, array $datos): array
{
    $resultados = $datos['resultados'] ?? null;
    if (!is_array($resultados) || count($resultados) < 1 || count($resultados) > 50) {
        throw new InvalidArgumentException('Agrega entre 1 y 50 productos resultantes.');
    }

    $procesoId = filter_var($datos['proceso_produccion_id'] ?? null, FILTER_VALIDATE_INT);
    $almacenDestino = texto_escalar($datos, 'almacen_destino');
    $claveIdempotencia = texto_escalar($datos, 'clave_idempotencia');
    $diferenciaDeclarada = filter_var(
        $datos['produccion_con_diferencia'] ?? false,
        FILTER_VALIDATE_BOOLEAN,
        FILTER_NULL_ON_FAILURE
    );
    $motivo = texto_escalar($datos, 'motivo');
    if (!$procesoId || $procesoId < 1 || $almacenDestino === '' || $claveIdempotencia === ''
        || strlen($claveIdempotencia) > 60 || $diferenciaDeclarada === null) {
        throw new InvalidArgumentException('Indica el proceso, destino y declaración de diferencia válidos.');
    }
    if (mb_strlen($motivo, 'UTF-8') > 500) {
        throw new InvalidArgumentException('La explicación de merma o equivalencia no puede exceder 500 caracteres.');
    }

    $productosResultado = [];
    foreach (array_values($resultados) as $indice => $resultado) {
        if (!is_array($resultado)) {
            throw new InvalidArgumentException('Cada resultado debe incluir un producto y una cantidad.');
        }
        $clave = strtoupper(texto_escalar($resultado, 'producto_clave'));
        if ($clave === '') {
            throw new InvalidArgumentException('Selecciona el producto de cada resultado.');
        }
        $productosResultado[] = [
            'clave' => $clave,
            'cantidad' => cantidad_positiva($resultado['cantidad'] ?? null),
            'kilogramos_ocupados' => $resultado['kilogramos_ocupados'] ?? null,
            'idempotencia' => "{$claveIdempotencia}:resultado:{$indice}",
        ];
    }

    $conexion = conexion_bd();
    try {
        $conexion->beginTransaction();
        $movimientosPorLlave = [];
        $consultarLlave = $conexion->prepare(
            'SELECT m.id, m.tarima, rp.kilogramos_ocupados
             FROM movimientos m
             LEFT JOIN resultados_produccion rp ON rp.movimiento_id = m.id
             WHERE m.clave_idempotencia = ?'
        );
        foreach ($productosResultado as $resultado) {
            $consultarLlave->execute([$resultado['idempotencia']]);
            $movimientosPorLlave[] = $consultarLlave->fetch();
        }
        $existentes = count(array_filter($movimientosPorLlave));
        if ($existentes > 0) {
            if ($existentes !== count($productosResultado)) {
                throw new DomainException('La llave ya se usó para un registro parcial; contacta a un supervisor.');
            }
            $procesoExistente = proceso_por_movimiento($conexion, (int) $movimientosPorLlave[0]['id']);
            if ($procesoExistente !== (int) $procesoId) {
                throw new DomainException('La llave de idempotencia pertenece a otro proceso.');
            }
            $lineaExistente = null;
            $lineaId = filter_var($datos['linea_automatizacion_id'] ?? null, FILTER_VALIDATE_INT);
            if ($lineaId) {
                $lineaExistente = obtener_linea_automatizacion(
                    $conexion,
                    (int) $lineaId,
                    (int) $usuarioActor['id']
                );
                if (!$lineaExistente) {
                    throw new DomainException('La línea no existe o no pertenece a tu usuario.');
                }
            }
            $conexion->commit();
            return [
                'id' => (int) $movimientosPorLlave[0]['id'],
                'tarima' => $movimientosPorLlave[0]['tarima'],
                'proceso_id' => $procesoExistente,
                'resultados' => array_map(
                    static fn(array $movimiento): array => [
                        'id' => (int) $movimiento['id'],
                        'tarima' => $movimiento['tarima'],
                        'kilogramos_ocupados' => $movimiento['kilogramos_ocupados'] === null
                            ? null
                            : (float) $movimiento['kilogramos_ocupados'],
                    ],
                    $movimientosPorLlave
                ),
                'linea' => $lineaExistente ? normalizar_linea_automatizacion($lineaExistente) : null,
                'duplicado' => true,
            ];
        }

        $lineaId = filter_var($datos['linea_automatizacion_id'] ?? null, FILTER_VALIDATE_INT);
        $paso = filter_var($datos['paso_automatizacion'] ?? null, FILTER_VALIDATE_INT);
        $flujoId = texto_escalar($datos, 'flujo_automatizacion_id');
        $camino = texto_escalar($datos, 'camino_automatizacion');
        $lineaIndicada = array_key_exists('linea_automatizacion_id', $datos)
            || array_key_exists('paso_automatizacion', $datos)
            || array_key_exists('flujo_automatizacion_id', $datos)
            || array_key_exists('camino_automatizacion', $datos);
        $lineaIdIndicada = isset($datos['linea_automatizacion_id']) && $datos['linea_automatizacion_id'] !== '';
        $iniciaLinea = $lineaIndicada && !$lineaIdIndicada;
        if ($lineaIndicada && (
            $paso === false || $paso < 0
            || !in_array($usuarioActor['rol'], ['operador', 'supervisor'], true)
            || ($lineaIdIndicada && (!$lineaId || $lineaId < 1))
            || ($iniciaLinea
                ? ($flujoId === '' || $paso !== 0 || $camino !== '')
                : (!$lineaId || $lineaId < 1 || $flujoId !== ''))
        )) {
            throw new InvalidArgumentException('La referencia de línea automatizada no es válida.');
        }
        $linea = null;
        if ($lineaIndicada && !$iniciaLinea) {
            $linea = obtener_linea_automatizacion(
                $conexion,
                (int) $lineaId,
                (int) $usuarioActor['id'],
                true
            );
            if (!$linea) {
                throw new DomainException('La línea no existe o no pertenece a tu usuario.');
            }
            validar_paso_linea_automatizacion($linea, (int) $paso, 'entrada_produccion', $camino);
        } elseif ($iniciaLinea) {
            $secuencia = secuencia_linea_automatizacion($flujoId);
            if (!in_array('entrada_produccion', $secuencia[0] ?? [], true)) {
                throw new DomainException('El movimiento no corresponde al primer paso de esta línea.');
            }
        }

        $consultaProceso = $conexion->prepare(
            'SELECT pp.id, pp.estado, salida.cantidad AS cantidad_entrada, salida.unidad AS unidad_entrada
             FROM procesos_produccion pp
             JOIN movimientos salida ON salida.id = pp.movimiento_salida_id
             WHERE pp.id = ? FOR UPDATE'
        );
        $consultaProceso->execute([(int) $procesoId]);
        $proceso = $consultaProceso->fetch();
        if (!$proceso || $proceso['estado'] !== 'Pendiente') {
            throw new DomainException('Selecciona una salida a producción pendiente y aún no cerrada.');
        }

        $idAlmacenDestino = buscar_almacen_id($almacenDestino);
        $consultaProducto = $conexion->prepare(
            'SELECT clave, unidad FROM productos WHERE clave = ? AND activo = 1'
        );
        $totalPorUnidad = [];
        $totalKg = 0.0;
        $convertiblesAKg = true;
        foreach ($productosResultado as &$resultado) {
            $consultaProducto->execute([$resultado['clave']]);
            $producto = $consultaProducto->fetch();
            if (!$producto) {
                throw new DomainException('Uno de los productos seleccionados no existe o está inactivo.');
            }
            validar_ruta_producto('entrada_produccion', $producto['clave'], '', $almacenDestino);
            $resultado['unidad'] = $producto['unidad'];
            $unidadProducto = strtolower($producto['unidad']);
            if (in_array($unidadProducto, ['cubetas', 'barriles'], true)) {
                if (!is_numeric($resultado['kilogramos_ocupados'])
                    || !is_finite((float) $resultado['kilogramos_ocupados'])
                    || (float) $resultado['kilogramos_ocupados'] <= 0) {
                    throw new InvalidArgumentException('Indica los kilos totales ocupados para cada resultado en cubetas o barriles.');
                }
                $resultado['kilogramos_ocupados'] = (float) $resultado['kilogramos_ocupados'];
                $totalKg += $resultado['kilogramos_ocupados'];
            } elseif ($resultado['kilogramos_ocupados'] !== null && $resultado['kilogramos_ocupados'] !== '') {
                throw new InvalidArgumentException('Los kilos ocupados solo aplican a productos medidos en cubetas o barriles.');
            } elseif ($unidadProducto === 'kg') {
                $resultado['kilogramos_ocupados'] = null;
                $totalKg += $resultado['cantidad'];
            } else {
                $resultado['kilogramos_ocupados'] = null;
                $convertiblesAKg = false;
            }
            $totalPorUnidad[$producto['unidad']] = ($totalPorUnidad[$producto['unidad']] ?? 0)
                + $resultado['cantidad'];
        }
        unset($resultado);

        $unidadEntrada = (string) $proceso['unidad_entrada'];
        $unidadesCoinciden = count($totalPorUnidad) === 1 && isset($totalPorUnidad[$unidadEntrada]);
        $cantidadCoincide = $unidadEntrada === 'kg' && $convertiblesAKg
            ? abs($totalKg - (float) $proceso['cantidad_entrada']) < 0.000001
            : ($unidadesCoinciden
                && abs((float) $totalPorUnidad[$unidadEntrada] - (float) $proceso['cantidad_entrada']) < 0.000001);
        $diferenciaKg = $unidadEntrada === 'kg' && $convertiblesAKg
            ? round((float) $proceso['cantidad_entrada'] - $totalKg, 3)
            : null;
        if ($cantidadCoincide && $diferenciaDeclarada) {
            throw new DomainException('La cantidad total coincide; desactiva la declaración de diferencia.');
        }
        if (!$cantidadCoincide && (!$diferenciaDeclarada || trim($motivo) === '')) {
            $cantidadEntrada = number_format((float) $proceso['cantidad_entrada'], 3, '.', '');
            throw new DomainException(
                "Los resultados no coinciden con la entrada ({$cantidadEntrada} {$unidadEntrada}). "
                . 'Declara la merma o equivalencia y explica el rendimiento de cada producto.'
            );
        }

        $fecha = (new DateTimeImmutable('now', new DateTimeZone('America/Mexico_City')))
            ->format('Y-m-d H:i:s');
        $insertarMovimiento = $conexion->prepare(
            'INSERT INTO movimientos
             (clave_idempotencia, tarima, producto_clave, tipo_movimiento, cantidad, unidad,
              almacen_origen_id, almacen_destino_id, referencia, po_folio, motivo,
              fecha_movimiento, fecha_proceso, saldo_origen_antes, saldo_origen_despues,
              saldo_destino_antes, saldo_destino_despues, usuario_id)
             VALUES (?, ?, ?, \'entrada_produccion\', ?, ?, NULL, ?, \'\', NULL, ?, ?, ?, NULL, NULL, ?, ?, ?)'
        );
        $resultadosGuardados = [];
        foreach ($productosResultado as $resultado) {
            $tarima = siguiente_folio($conexion, 'tarima');
            $saldoAntes = saldo_bloqueado($conexion, $tarima, $resultado['clave'], $idAlmacenDestino);
            $saldoDespues = $saldoAntes + $resultado['cantidad'];
            guardar_saldo($conexion, $tarima, $resultado['clave'], $idAlmacenDestino, $saldoDespues);
            $insertarMovimiento->execute([
                $resultado['idempotencia'],
                $tarima,
                $resultado['clave'],
                $resultado['cantidad'],
                $resultado['unidad'],
                $idAlmacenDestino,
                $motivo,
                $fecha,
                $fecha,
                $saldoAntes,
                $saldoDespues,
                $usuarioActor['id'],
            ]);
            $resultadosGuardados[] = [
                'id' => (int) $conexion->lastInsertId(),
                'tarima' => $tarima,
                'producto_clave' => $resultado['clave'],
                'cantidad' => $resultado['cantidad'],
                'unidad' => $resultado['unidad'],
                'kilogramos_ocupados' => $resultado['kilogramos_ocupados'],
            ];
        }

        $idMovimiento = $resultadosGuardados[0]['id'];
        $estado = $diferenciaDeclarada ? 'Diferencia' : 'Completado';
        $cerrarProceso = $conexion->prepare(
            'UPDATE procesos_produccion
             SET movimiento_entrada_id = ?, estado = ?, diferencia_kg = ?
             WHERE id = ? AND estado = \'Pendiente\''
        );
        $cerrarProceso->execute([$idMovimiento, $estado, $diferenciaKg, (int) $procesoId]);
        if ($cerrarProceso->rowCount() !== 1) {
            throw new DomainException('Otra captura ya cerró este proceso; actualiza y vuelve a seleccionar la salida pendiente.');
        }
        $vincularResultado = $conexion->prepare(
            'INSERT INTO resultados_produccion (proceso_id, movimiento_id, kilogramos_ocupados)
             VALUES (?, ?, ?)'
        );
        foreach ($resultadosGuardados as $resultado) {
            $vincularResultado->execute([
                (int) $procesoId,
                $resultado['id'],
                $resultado['kilogramos_ocupados'],
            ]);
        }

        $lineaResultado = $linea
            ? avanzar_linea_automatizacion(
                $conexion,
                $linea,
                (int) $paso,
                $idMovimiento,
                'entrada_produccion',
                $resultadosGuardados[0]['tarima'],
                $resultadosGuardados[0]['producto_clave'],
                $camino,
                (int) $procesoId
            )
            : ($iniciaLinea
                ? crear_linea_desde_primer_paso(
                    $conexion,
                    (int) $usuarioActor['id'],
                    $flujoId,
                    $idMovimiento,
                    'entrada_produccion',
                    $resultadosGuardados[0]['tarima'],
                    $resultadosGuardados[0]['producto_clave'],
                    (int) $procesoId
                )
                : null);

        $conexion->commit();
        return [
            'id' => $idMovimiento,
            'tarima' => $resultadosGuardados[0]['tarima'],
            'proceso_id' => (int) $procesoId,
            'resultados' => $resultadosGuardados,
            'linea' => $lineaResultado,
            'duplicado' => false,
        ];
    } catch (Throwable $error) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        throw $error;
    }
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
    $folioPO = strtoupper(texto_escalar($datos, 'po_folio')) ?: null;
    $nombreAlmacenOrigen = texto_escalar($datos, 'almacen_origen') ?: null;
    $nombreAlmacenDestino = texto_escalar($datos, 'almacen_destino') ?: null;
    $caminoAutomatizacion = texto_escalar($datos, 'camino_automatizacion');
    $flujoAutomatizacionId = texto_escalar($datos, 'flujo_automatizacion_id');
    $lineaIndicada = array_key_exists('linea_automatizacion_id', $datos)
        || array_key_exists('paso_automatizacion', $datos)
        || array_key_exists('camino_automatizacion', $datos)
        || array_key_exists('flujo_automatizacion_id', $datos);
    $lineaId = filter_var($datos['linea_automatizacion_id'] ?? null, FILTER_VALIDATE_INT);
    $pasoAutomatizacion = filter_var($datos['paso_automatizacion'] ?? null, FILTER_VALIDATE_INT);
    $lineaIdIndicada = array_key_exists('linea_automatizacion_id', $datos)
        && $datos['linea_automatizacion_id'] !== null
        && $datos['linea_automatizacion_id'] !== '';
    $iniciaLineaAutomatizacion = $lineaIndicada && !$lineaIdIndicada;
    if ($diferenciaProduccion === null) {
        throw new InvalidArgumentException('La declaración de diferencia de producción no es válida.');
    }
    if (
        $lineaIndicada
        && (
            $pasoAutomatizacion === false || $pasoAutomatizacion < 0
            || !in_array($usuarioActor['rol'], ['operador', 'supervisor'], true)
            || ($lineaIdIndicada && (!$lineaId || $lineaId < 1))
            || ($iniciaLineaAutomatizacion
                ? ($flujoAutomatizacionId === '' || $pasoAutomatizacion !== 0 || $caminoAutomatizacion !== '')
                : (!$lineaId || $lineaId < 1 || $flujoAutomatizacionId !== ''))
        )
    ) {
        throw new InvalidArgumentException('La referencia de línea automatizada no es válida.');
    }
    if ($iniciaLineaAutomatizacion) {
        $secuenciaInicial = secuencia_linea_automatizacion($flujoAutomatizacionId);
        if (!in_array($tipo_movimiento, $secuenciaInicial[0] ?? [], true)) {
            throw new DomainException('El movimiento no corresponde al primer paso de esta línea.');
        }
    }

    if (!$lineaIndicada && $caminoAutomatizacion !== '') {
        throw new InvalidArgumentException('La selección de camino requiere una línea automatizada.');
    }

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
            $lineaExistente = $lineaId
                ? obtener_linea_automatizacion($conexion, (int) $lineaId, (int) $usuarioActor['id'])
                : ($iniciaLineaAutomatizacion
                    ? obtener_linea_por_movimiento(
                        $conexion,
                        (int) $movimientoExistente['id'],
                        (int) $usuarioActor['id']
                    )
                    : null);
            if ($lineaId && !$lineaExistente) {
                throw new DomainException('La línea no existe o no pertenece a tu usuario.');
            }
            if ($iniciaLineaAutomatizacion && !$lineaExistente) {
                throw new DomainException('El movimiento ya existe, pero no se encontró el avance de su línea.');
            }
            $conexion->commit();
            return [
                'id' => (int) $movimientoExistente['id'],
                'tarima' => $movimientoExistente['tarima'],
                'proceso_id' => $procesoExistente,
                'linea' => $lineaExistente ? normalizar_linea_automatizacion($lineaExistente) : null,
                'duplicado' => true,
            ];
        }

        $lineaAutomatizacion = null;
        if ($lineaIndicada && !$iniciaLineaAutomatizacion) {
            $lineaAutomatizacion = obtener_linea_automatizacion(
                $conexion,
                (int) $lineaId,
                (int) $usuarioActor['id'],
                true
            );
            if (!$lineaAutomatizacion) {
                throw new DomainException('La línea no existe o no pertenece a tu usuario.');
            }
            validar_paso_linea_automatizacion(
                $lineaAutomatizacion,
                (int) $pasoAutomatizacion,
                $tipo_movimiento,
                $caminoAutomatizacion
            );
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
            $conexion->prepare(
                'INSERT INTO resultados_produccion (proceso_id, movimiento_id) VALUES (?, ?)'
            )->execute([(int) $procesoId, $idMovimiento]);
            $procesoResultado = (int) $procesoId;
        }

        if ($orden) {
            $consultaSurtido->execute([$folioPO]);
            if ((float) $consultaSurtido->fetchColumn() >= (float) $orden['cantidad'] - 0.000001) {
                $actualizacionOrden = $conexion->prepare("UPDATE ordenes_compra SET estado = 'Surtida' WHERE clave = ?");
                $actualizacionOrden->execute([$folioPO]);
            }
        }

        $lineaResultado = $lineaAutomatizacion
            ? avanzar_linea_automatizacion(
                $conexion,
                $lineaAutomatizacion,
                (int) $pasoAutomatizacion,
                $idMovimiento,
                $tipo_movimiento,
                $tarima,
                $claveProducto,
                $caminoAutomatizacion,
                $procesoResultado
            )
            : ($iniciaLineaAutomatizacion
                ? crear_linea_desde_primer_paso(
                    $conexion,
                    (int) $usuarioActor['id'],
                    $flujoAutomatizacionId,
                    $idMovimiento,
                    $tipo_movimiento,
                    $tarima,
                    $claveProducto,
                    $procesoResultado
                )
                : null);
        $conexion->commit();
        return [
            'id' => $idMovimiento,
            'tarima' => $tarima,
            'proceso_id' => $procesoResultado,
            'linea' => $lineaResultado,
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
                $lineaExistente = $lineaId
                    ? obtener_linea_automatizacion($conexion, (int) $lineaId, (int) $usuarioActor['id'])
                    : ($iniciaLineaAutomatizacion
                        ? obtener_linea_por_movimiento(
                            $conexion,
                            (int) $movimientoExistente['id'],
                            (int) $usuarioActor['id']
                        )
                        : null);
                if ($lineaId && !$lineaExistente) {
                    throw new DomainException('La línea no existe o no pertenece a tu usuario.');
                }
                if ($iniciaLineaAutomatizacion && !$lineaExistente) {
                    throw new DomainException('El movimiento ya existe, pero no se encontró el avance de su línea.');
                }
                return [
                    'id' => (int) $movimientoExistente['id'],
                    'tarima' => $movimientoExistente['tarima'],
                    'proceso_id' => proceso_por_movimiento($conexion, (int) $movimientoExistente['id']),
                    'linea' => $lineaExistente ? normalizar_linea_automatizacion($lineaExistente) : null,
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
