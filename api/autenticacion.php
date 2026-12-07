<?php
declare(strict_types=1);
require_once __DIR__ . '/_comun.php';
iniciar_api();

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        responder_json(['usuario' => usuario_actual()]);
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
    $consulta = conexion_bd()->prepare(
        'SELECT id, nombre_usuario, nombre_visible, rol, hash_contrasena
         FROM usuarios WHERE nombre_usuario = ? AND activo = 1'
    );
    $consulta->execute([$nombre_usuario]);
    $usuario = $consulta->fetch();
    if (!$usuario || !password_verify($contrasena, $usuario['hash_contrasena'])) {
        responder_json(['error' => 'Usuario o contraseña incorrectos.'], 401);
    }

    session_regenerate_id(true);
    unset($usuario['hash_contrasena']);
    $_SESSION['usuario'] = $usuario;
    responder_json(['usuario' => $usuario]);
} catch (Throwable $error) {
    error_api($error);
}
