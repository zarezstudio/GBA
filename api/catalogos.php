<?php
declare(strict_types=1);
require_once __DIR__ . '/_comun.php';
iniciar_api();

try {
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $usuario = exigir_rol(['operador', 'supervisor']);
        $datos = [
            'productos' => conexion_bd()->query(
                'SELECT clave, descripcion, corte, medida, azucar, presentacion, unidad
                 FROM productos WHERE activo = 1 ORDER BY clave'
            )->fetchAll(),
            'almacenes' => conexion_bd()->query(
                'SELECT id, nombre, descripcion FROM almacenes WHERE activo = 1 ORDER BY nombre'
            )->fetchAll(),
        ];
        if ($usuario['rol'] === 'supervisor') {
            $datos['usuarios'] = conexion_bd()->query(
                'SELECT id, nombre_usuario, nombre_visible, rol, activo FROM usuarios ORDER BY nombre_usuario'
            )->fetchAll();
        }
        responder_json($datos);
    }
    exigir_metodo('POST');
    exigir_rol(['supervisor']);
    $datos = datos_solicitud();
    $accion = texto_escalar($datos, 'accion');
    if ($accion === 'producto') {
        $producto = [
            strtoupper(texto_escalar($datos, 'clave')),
            texto_escalar($datos, 'descripcion'),
            texto_escalar($datos, 'corte'),
            texto_escalar($datos, 'medida'),
            texto_escalar($datos, 'azucar'),
            texto_escalar($datos, 'presentacion'),
            texto_escalar($datos, 'unidad'),
        ];
        if ($producto[0] === '' || $producto[1] === '' || $producto[5] === '' || $producto[6] === '') {
            throw new InvalidArgumentException('Clave, descripción, presentación y unidad son obligatorias.');
        }
        conexion_bd()->prepare(
            'INSERT INTO productos (clave, descripcion, corte, medida, azucar, presentacion, unidad)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute($producto);
        responder_json(['correcto' => true], 201);
    }
    if ($accion === 'almacen') {
        $nombre = texto_escalar($datos, 'nombre');
        if ($nombre === '') {
            throw new InvalidArgumentException('El nombre del almacén es obligatorio.');
        }
        conexion_bd()->prepare('INSERT INTO almacenes (nombre, descripcion) VALUES (?, ?)')
            ->execute([$nombre, texto_escalar($datos, 'descripcion')]);
        responder_json(['correcto' => true], 201);
    }
    if ($accion === 'usuario') {
        $nombre_usuario = strtolower(texto_escalar($datos, 'nombre_usuario'));
        $nombreVisible = texto_escalar($datos, 'nombre_visible');
        $rol = texto_escalar($datos, 'rol');
        $contrasena = texto_escalar($datos, 'contrasena');
        if ($nombre_usuario === '' || $nombreVisible === '' || !in_array($rol, ['operador', 'supervisor', 'gerencia'], true)) {
            throw new InvalidArgumentException('Usuario, nombre y rol válido son obligatorios.');
        }
        if (strlen($contrasena) < 8) {
            throw new InvalidArgumentException('La contraseña debe tener al menos 8 caracteres.');
        }
        conexion_bd()->prepare(
            'INSERT INTO usuarios (nombre_usuario, nombre_visible, rol, hash_contrasena)
             VALUES (?, ?, ?, ?)'
        )->execute([$nombre_usuario, $nombreVisible, $rol, password_hash($contrasena, PASSWORD_DEFAULT)]);
        responder_json(['correcto' => true], 201);
    }
    throw new InvalidArgumentException('Acción de catálogo no válida.');
} catch (Throwable $error) {
    error_api($error);
}
