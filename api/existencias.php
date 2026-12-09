<?php
declare(strict_types=1);
require_once __DIR__ . '/_comun.php';
iniciar_api();

try {
    exigir_metodo('GET');
    exigir_rol(['supervisor', 'gerencia']);
    $filtros = [
        'busqueda' => trim((string) ($_GET['busqueda'] ?? '')),
        'almacen' => trim((string) ($_GET['almacen'] ?? '')),
        'producto_clave' => strtoupper(trim((string) ($_GET['producto_clave'] ?? ''))),
    ];
    $filas = listar_existencias(array_filter($filtros, static fn(string $valor): bool => $valor !== ''));
    if (($_GET['exportacion'] ?? '') === 'excel') {
        header_remove('Content-Type');
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="existencias-' . date('Y-m-d') . '.csv"');
        echo "\xEF\xBB\xBF";
        $salida = fopen('php://output', 'w');
        fputcsv($salida, ['Tarima', 'Clave', 'Producto', 'Almacén', 'Existencia', 'Unidad'], ';', '"', '\\');
        foreach ($filas as $fila) {
            fputcsv($salida, [
                texto_seguro_excel($fila['tarima']),
                texto_seguro_excel($fila['producto_clave']),
                texto_seguro_excel($fila['producto']),
                texto_seguro_excel($fila['almacen']),
                $fila['cantidad'],
                texto_seguro_excel($fila['unidad']),
            ], ';', '"', '\\');
        }
        fclose($salida);
        exit;
    }
    responder_json($filas);
} catch (Throwable $error) {
    error_api($error);
}

function texto_seguro_excel(string $valor): string
{
    return preg_match('/^[\s]*[=+\-@]/u', $valor) ? "'" . $valor : $valor;
}
