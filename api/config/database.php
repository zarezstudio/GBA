<?php
declare(strict_types=1);

function cargar_entorno(): void
{
    static $cargado = false;
    if ($cargado) {
        return;
    }

    $archivoEntorno = dirname(__DIR__, 2) . '/.env';
    if (!is_file($archivoEntorno)) {
        throw new RuntimeException('Falta el archivo .env. Copia .env.example y configura MySQL.');
    }

    foreach (file($archivoEntorno, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $linea) {
        $linea = trim($linea);
        if ($linea === '' || str_starts_with($linea, '#') || !str_contains($linea, '=')) {
            continue;
        }
        [$clave, $valor] = explode('=', $linea, 2);
        $clave = trim($clave);
        $valor = trim($valor);
        if (strlen($valor) >= 2 && (
            ($valor[0] === '"' && $valor[-1] === '"') ||
            ($valor[0] === "'" && $valor[-1] === "'")
        )) {
            $valor = substr($valor, 1, -1);
        }
        $_ENV[$clave] = $valor;
    }
    date_default_timezone_set($_ENV['ZONA_HORARIA'] ?? 'America/Mexico_City');
    $cargado = true;
}

function conexion_bd(): PDO
{
    static $conexion = null;
    if ($conexion instanceof PDO) {
        return $conexion;
    }

    cargar_entorno();
    $servidor = $_ENV['BD_SERVIDOR'] ?? '127.0.0.1';
    $puerto = $_ENV['BD_PUERTO'] ?? '3306';
    $nombre = $_ENV['BD_NOMBRE'] ?? 'kardex_gba';
    $juegoCaracteres = 'utf8mb4';
    $dsn = "mysql:host={$servidor};port={$puerto};dbname={$nombre};charset={$juegoCaracteres}";
    $conexion = new PDO($dsn, $_ENV['BD_USUARIO'] ?? 'root', $_ENV['BD_CONTRASENA'] ?? '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    $conexion->exec("SET time_zone = '-06:00'");
    return $conexion;
}
