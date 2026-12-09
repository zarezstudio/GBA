<?php
declare(strict_types=1);

function paginas_aplicacion(): array
{
    return [
        'movimiento' => '/captura/panel.html',
        'automatizar' => '/automatizar/automatizar.html',
        'kardex' => '/kardex/historial.html',
        'existencias' => '/existencias/reporte.html',
        'ordenes' => '/ordenes/ordenes.html',
        'catalogos' => '/catalogos/catalogos.html',
        'carga' => '/importacion/importacion.html',
    ];
}

function iniciar_sesion_aplicacion(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_set_cookie_params([
        'httponly' => true,
        'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'samesite' => 'Strict',
        'path' => '/',
    ]);
    session_start();
}

function rutas_opacas_sesion(bool $regenerar = false): array
{
    iniciar_sesion_aplicacion();
    $paginas = paginas_aplicacion();
    $claves = $_SESSION['rutas_opacas'] ?? null;
    $validas = is_array($claves) && array_keys($claves) === array_keys($paginas);

    if ($validas) {
        $tokens = [];
        foreach ($claves as $token) {
            if (!is_string($token) || !preg_match('/\A[a-f0-9]{64}\z/', $token) || in_array($token, $tokens, true)) {
                $validas = false;
                break;
            }
            $tokens[] = $token;
        }
    }

    if ($regenerar || !$validas) {
        $claves = [];
        foreach ($paginas as $pagina => $_archivo) {
            do {
                $token = bin2hex(random_bytes(32));
            } while (in_array($token, $claves, true));
            $claves[$pagina] = $token;
        }
        $_SESSION['rutas_opacas'] = $claves;
    }

    return array_map(static fn(string $token): string => '/app/' . $token, $claves);
}

function archivo_ruta_opaca(string $token): ?string
{
    rutas_opacas_sesion();
    $pagina = array_search($token, $_SESSION['rutas_opacas'], true);
    if ($pagina === false) {
        return null;
    }

    return dirname(__DIR__, 2) . paginas_aplicacion()[$pagina];
}
