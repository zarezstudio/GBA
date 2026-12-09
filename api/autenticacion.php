<?php
declare(strict_types=1);
require_once __DIR__ . '/_comun.php';
iniciar_api();

function autenticar_usuario_con_limite(string $nombreUsuario, string $contrasena): array
{
    $conexion = conexion_bd();
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? 'unknown');
    $claveIp = hash('sha256', 'ip:' . $ip);
    $claveUsuario = hash('sha256', 'usuario:' . $nombreUsuario);
    $maximos = [$claveIp => 20, $claveUsuario => 5];

    $conexion->exec(
        'DELETE FROM autenticacion_intentos
         WHERE actualizada_en < DATE_SUB(NOW(), INTERVAL 1 DAY)'
    );
    $conexion->beginTransaction();
    try {
        $insertar = $conexion->prepare(
            'INSERT IGNORE INTO autenticacion_intentos (clave, fallos, inicio_ventana)
             VALUES (?, 0, NOW())'
        );
        $consultar = $conexion->prepare(
            'SELECT clave, fallos, inicio_ventana, bloqueado_hasta,
                    inicio_ventana <= DATE_SUB(NOW(), INTERVAL 15 MINUTE) AS ventana_vencida,
                    GREATEST(1, TIMESTAMPDIFF(SECOND, NOW(), bloqueado_hasta)) AS espera
             FROM autenticacion_intentos
             WHERE clave = ?
             FOR UPDATE'
        );
        $actualizar = $conexion->prepare(
            'UPDATE autenticacion_intentos
             SET fallos = ?, inicio_ventana = ?, bloqueado_hasta = ?, actualizada_en = NOW()
             WHERE clave = ?'
        );
        $obtenerLimite = static function (string $clave) use ($insertar, $consultar, $actualizar, $maximos): array {
            $insertar->execute([$clave]);
            $consultar->execute([$clave]);
            $limite = $consultar->fetch();
            if (!$limite) {
                throw new RuntimeException('No se pudo consultar el límite de inicio de sesión.');
            }
            if ((int) $limite['ventana_vencida'] === 1) {
                $inicioVentana = date('Y-m-d H:i:s');
                $actualizar->execute([0, $inicioVentana, null, $clave]);
                $limite['fallos'] = 0;
                $limite['inicio_ventana'] = $inicioVentana;
                $limite['bloqueado_hasta'] = null;
            }
            $limite['maximo'] = $maximos[$clave];
            return $limite;
        };
        $guardarFallo = static function (array $limite) use ($actualizar): void {
            $fallos = (int) $limite['fallos'] + 1;
            $inicioVentana = $fallos >= $limite['maximo'] ? date('Y-m-d H:i:s') : null;
            $bloqueadoHasta = $fallos >= $limite['maximo']
                ? date('Y-m-d H:i:s', time() + 15 * 60)
                : null;
            $actualizar->execute([$fallos, $inicioVentana ?? $limite['inicio_ventana'], $bloqueadoHasta, $limite['clave']]);
        };

        $limiteIp = $obtenerLimite($claveIp);
        $limiteUsuario = $obtenerLimite($claveUsuario);
        $espera = max(
            (int) ($limiteIp['espera'] ?? 0),
            (int) ($limiteUsuario['espera'] ?? 0)
        );
        if ($espera > 0) {
            $conexion->commit();
            return ['usuario' => null, 'espera' => $espera];
        }

        $consulta = $conexion->prepare(
            'SELECT id, nombre_usuario, nombre_visible, rol, hash_contrasena
             FROM usuarios
             WHERE nombre_usuario = ? AND activo = 1 AND (? = 1 OR es_demo = 0)'
        );
        $permitirDemo = ($_ENV['ENTORNO_APLICACION'] ?? 'production') === 'local';
        $consulta->execute([$nombreUsuario, $permitirDemo ? 1 : 0]);
        $usuario = $consulta->fetch();
        $hash = $usuario['hash_contrasena']
            ?? '$2y$12$cCDwEisp2jWxNo3aKTI.Ps.jUSQ7CeW3.S9bz8qtE3E3dShgLZ5/m';
        $contrasenaValida = password_verify($contrasena, $hash);

        if (!$usuario || !$contrasenaValida) {
            $guardarFallo($limiteIp);
            $guardarFallo($limiteUsuario);
            $conexion->commit();
            return ['usuario' => null, 'espera' => 0];
        }

        $actualizar->execute([0, date('Y-m-d H:i:s'), null, $claveUsuario]);
        $conexion->commit();
        unset($usuario['hash_contrasena']);
        return ['usuario' => $usuario, 'espera' => 0];
    } catch (Throwable $error) {
        if ($conexion->inTransaction()) {
            $conexion->rollBack();
        }
        throw $error;
    }
}

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        responder_json([
            'usuario' => usuario_actual(),
            'rutas' => rutas_opacas_sesion(),
        ]);
    }
    exigir_metodo('POST');
    $datos = datos_solicitud();
    $accion = texto_escalar($datos, 'accion');
    if ($accion === 'logout') {
        $_SESSION = [];
        session_destroy();
        responder_json(['correcto' => true]);
    }
    if ($accion !== 'login') {
        throw new InvalidArgumentException('Acción de autenticación no válida.');
    }

    $nombre_usuario = strtolower(texto_escalar($datos, 'nombre_usuario'));
    $contrasena = texto_escalar($datos, 'contrasena');
    $resultado = autenticar_usuario_con_limite($nombre_usuario, $contrasena);
    if ($resultado['espera'] > 0) {
        header('Retry-After: ' . $resultado['espera']);
        responder_json(['error' => 'Demasiados intentos. Espera antes de volver a intentarlo.'], 429);
    }
    $usuario = $resultado['usuario'];
    if (!$usuario) {
        responder_json(['error' => 'Usuario o contraseña incorrectos.'], 401);
    }

    session_regenerate_id(true);
    $_SESSION['usuario'] = $usuario;
    responder_json([
        'usuario' => $usuario,
        'rutas' => rutas_opacas_sesion(true),
    ]);
} catch (Throwable $error) {
    error_api($error);
}
