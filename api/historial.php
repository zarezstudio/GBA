<?php
declare(strict_types=1);
require_once __DIR__ . '/_comun.php';
iniciar_api();

try {
    exigir_metodo('GET');
    exigir_rol(['supervisor', 'gerencia']);
    $filtros = [
        'tarima' => trim((string) ($_GET['tarima'] ?? '')),
        'producto_clave' => strtoupper(trim((string) ($_GET['producto_clave'] ?? ''))),
        'tipo_movimiento' => trim((string) ($_GET['tipo_movimiento'] ?? '')),
        'almacen' => trim((string) ($_GET['almacen'] ?? '')),
        'desde' => trim((string) ($_GET['desde'] ?? '')),
        'hasta' => trim((string) ($_GET['hasta'] ?? '')),
    ];
    $filas = listar_movimientos(array_filter($filtros, static fn(string $valor): bool => $valor !== ''));
    if (($_GET['exportacion'] ?? '') === 'excel') {
        $formato = strtolower(trim((string) ($_GET['formato'] ?? 'csv')));
        if (!in_array($formato, ['csv', 'xlsx'], true)) {
            throw new InvalidArgumentException('El formato debe ser CSV o XLSX.');
        }
        $etiquetasTipos = [
            'recepcion' => 'Entrada por recepción',
            'maquila_iqf' => 'Entrada maquila IQF',
            'salida_produccion' => 'Salida a producción',
            'entrada_produccion' => 'Entrada de producción',
            'traspaso' => 'Traspaso',
            'embarque' => 'Salida por embarque',
            'detector_metales' => 'Paso por detector',
            'ajuste_entrada' => 'Ajuste de entrada',
            'ajuste_salida' => 'Ajuste de salida',
        ];
        if ($formato === 'xlsx') {
            $filasXlsx = array_map(
                static function (array $fila) use ($etiquetasTipos): array {
                    $almacenOrigen = $fila['almacen_origen'];
                    $almacenDestino = $fila['almacen_destino'];
                    if ($almacenOrigen === null) {
                        $almacenOrigen = match ($fila['tipo_movimiento']) {
                            'recepcion' => 'Recepción',
                            'maquila_iqf' => 'Maquila IQF',
                            'entrada_produccion' => 'Producción',
                            default => null,
                        };
                    }
                    if ($almacenDestino === null && $fila['tipo_movimiento'] === 'salida_produccion') {
                        $almacenDestino = 'Producción';
                    }

                    return [
                        $fila['fecha_movimiento'],
                        $fila['fecha_captura'],
                        $etiquetasTipos[$fila['tipo_movimiento']] ?? $fila['tipo_movimiento'],
                        $fila['tarima'],
                        $fila['producto_clave'],
                        $fila['producto'],
                        $almacenOrigen,
                        $almacenDestino,
                        (float) $fila['cantidad'],
                        $fila['unidad'],
                        $fila['kilogramos_ocupados'] === null ? null : (float) $fila['kilogramos_ocupados'],
                        $fila['diferencia_kg'] === null ? null : (float) $fila['diferencia_kg'],
                        $fila['saldo_origen_despues'] === null ? null : (float) $fila['saldo_origen_despues'],
                        $fila['saldo_destino_despues'] === null ? null : (float) $fila['saldo_destino_despues'],
                        $fila['referencia'],
                        $fila['po_folio'],
                        $fila['motivo'],
                        $fila['usuario_nombre'],
                    ];
                },
                $filas
            );
            exportar_xlsx(
                'Kardex-' . date('Y-m-d') . '.xlsx',
                [
                    'Fecha movimiento', 'Fecha captura', 'Movimiento', 'Tarima', 'Clave', 'Producto',
                    'Almacén origen', 'Almacén destino', 'Cantidad', 'Unidad', 'Kilos ocupados', 'Diferencia kg del proceso', 'Saldo origen después',
                    'Saldo destino después', 'Referencia', 'PO', 'Motivo', 'Usuario',
                ],
                $filasXlsx
            );
        }

        header_remove('Content-Type');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="Kardex-' . date('Y-m-d') . '.csv"');
        echo "\xEF\xBB\xBF";
        $salida = fopen('php://output', 'w');
        fputcsv($salida, [
            'Fecha movimiento', 'Fecha captura', 'Movimiento', 'Tarima', 'Clave', 'Producto',
            'Almacén origen', 'Almacén destino', 'Cantidad', 'Unidad', 'Kilos ocupados', 'Diferencia kg del proceso', 'Saldo origen después',
            'Saldo destino después', 'Referencia', 'PO', 'Motivo', 'Usuario',
        ], ';', '"', '\\');
        foreach ($filas as $fila) {
            $almacenOrigen = $fila['almacen_origen'];
            $almacenDestino = $fila['almacen_destino'];
            if ($almacenOrigen === null) {
                $almacenOrigen = match ($fila['tipo_movimiento']) {
                    'recepcion' => 'Recepción',
                    'maquila_iqf' => 'Maquila IQF',
                    'entrada_produccion' => 'Producción',
                    default => null,
                };
            }
            if ($almacenDestino === null && $fila['tipo_movimiento'] === 'salida_produccion') {
                $almacenDestino = 'Producción';
            }
            fputcsv($salida, [
                texto_seguro_excel($fila['fecha_movimiento']),
                $fila['fecha_captura'],
                texto_seguro_excel($etiquetasTipos[$fila['tipo_movimiento']] ?? $fila['tipo_movimiento']),
                texto_seguro_excel($fila['tarima']),
                texto_seguro_excel($fila['producto_clave']),
                texto_seguro_excel($fila['producto']),
                texto_seguro_excel($almacenOrigen),
                texto_seguro_excel($almacenDestino),
                $fila['cantidad'],
                texto_seguro_excel($fila['unidad']),
                $fila['kilogramos_ocupados'],
                $fila['diferencia_kg'],
                texto_seguro_excel($fila['saldo_origen_despues']),
                texto_seguro_excel($fila['saldo_destino_despues']),
                texto_seguro_excel($fila['referencia']),
                texto_seguro_excel($fila['po_folio']),
                texto_seguro_excel($fila['motivo']),
                texto_seguro_excel($fila['usuario_nombre']),
            ], ';', '"', '\\');
        }
        fclose($salida);
        exit;
    }
    responder_json($filas);
} catch (Throwable $error) {
    error_api($error);
}

function texto_seguro_excel(?string $valor): string
{
    if ($valor === null) {
        return '—';
    }
    return preg_match('/^[\s]*[=+\-@]/u', $valor) ? "'" . $valor : $valor;
}
