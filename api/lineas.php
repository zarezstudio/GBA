<?php
declare(strict_types=1);
require_once __DIR__ . '/_comun.php';
iniciar_api();

try {
    $usuario = exigir_rol(['operador', 'supervisor']);
    $conexion = conexion_bd();
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $consulta = $conexion->prepare(
            "SELECT * FROM lineas_automatizacion
             WHERE usuario_id = ? AND paso_actual > 0 AND estado IN ('En proceso', 'En pausa')
             ORDER BY fecha_actualizacion DESC, id DESC"
        );
        $consulta->execute([(int) $usuario['id']]);
        responder_json(array_map('normalizar_linea_automatizacion', $consulta->fetchAll()));
    }

    exigir_metodo('POST');
    $datos = datos_solicitud();
    $accion = texto_escalar($datos, 'accion');
    if (!in_array($accion, ['pausar', 'retomar'], true)) {
        throw new InvalidArgumentException('La acción de línea no es válida.');
    }
    $lineaId = filter_var($datos['linea_id'] ?? null, FILTER_VALIDATE_INT);
    if (!$lineaId || $lineaId < 1) {
        throw new InvalidArgumentException('Indica una línea válida.');
    }

    $conexion->beginTransaction();
    $linea = obtener_linea_automatizacion($conexion, (int) $lineaId, (int) $usuario['id'], true);
    if (!$linea) {
        throw new DomainException('La línea no existe o no pertenece a tu usuario.');
    }
    if ((int) $linea['paso_actual'] < 1) {
        throw new DomainException('La línea aún no tiene movimientos guardados y no puede pausarse ni retomarse.');
    }
    if ($linea['estado'] === 'Completada') {
        throw new DomainException('La línea ya está completada y no se puede retomar.');
    }
    $nuevoEstado = $accion === 'pausar' ? 'En pausa' : 'En proceso';
    $actualizar = $conexion->prepare(
        'UPDATE lineas_automatizacion SET estado = ? WHERE id = ? AND usuario_id = ?'
    );
    $actualizar->execute([$nuevoEstado, (int) $lineaId, (int) $usuario['id']]);
    $linea = obtener_linea_automatizacion($conexion, (int) $lineaId, (int) $usuario['id']);
    if (!$linea) {
        throw new RuntimeException('No se pudo recuperar la línea actualizada.');
    }
    $conexion->commit();
    responder_json(normalizar_linea_automatizacion($linea));
} catch (Throwable $error) {
    if (isset($conexion) && $conexion instanceof PDO && $conexion->inTransaction()) {
        $conexion->rollBack();
    }
    error_api($error);
}
