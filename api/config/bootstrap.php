<?php
declare(strict_types=1);

require_once __DIR__ . '/database.php';

function iniciar_api(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_set_cookie_params([
            'httponly' => true,
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'samesite' => 'Strict',
            'path' => '/',
        ]);
        session_start();
    }
}

function responder_json(array $datos, int $estado = 200): never
{
    http_response_code($estado);
    echo json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function datos_solicitud(): array
{
    $contenido = file_get_contents('php://input');
    $datos = json_decode($contenido ?: '[]', true);
    if (!is_array($datos)) {
        responder_json(['error' => 'El cuerpo de la solicitud debe ser JSON válido.'], 400);
    }
    return $datos;
}

function exigir_metodo(string ...$metodos): void
{
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', $metodos, true)) {
        header('Allow: ' . implode(', ', $metodos));
        responder_json(['error' => 'Método no permitido.'], 405);
    }
}

function usuario_actual(): ?array
{
    return $_SESSION['usuario'] ?? null;
}

function exigir_autenticacion(): array
{
    $usuario = usuario_actual();
    if (!$usuario) {
        responder_json(['error' => 'Inicia sesión para continuar.'], 401);
    }
    return $usuario;
}

function exigir_rol(array $roles): array
{
    $usuario = exigir_autenticacion();
    if (!in_array($usuario['rol'], $roles, true)) {
        responder_json(['error' => 'Tu rol no tiene permiso para esta acción.'], 403);
    }
    return $usuario;
}

function error_api(Throwable $error): never
{
    if ($error instanceof DomainException || $error instanceof InvalidArgumentException) {
        responder_json(['error' => $error->getMessage()], 400);
    }
    if ($error instanceof PDOException && $error->getCode() === '23000') {
        responder_json(['error' => 'Ese registro ya existe o está relacionado con otros datos.'], 409);
    }
    error_log((string) $error);
    responder_json(['error' => 'Ocurrió un error interno. Revisa el log del servidor.'], 500);
}

function texto_escalar(array $datos, string $clave, string $valorPredeterminado = ''): string
{
    $valor = $datos[$clave] ?? $valorPredeterminado;
    if (!is_scalar($valor)) {
        throw new InvalidArgumentException("El campo {$clave} no es válido.");
    }
    return trim((string) $valor);
}

function cantidad_positiva(mixed $valor): float
{
    if (!is_numeric($valor)) {
        throw new InvalidArgumentException('La cantidad debe ser un número positivo.');
    }
    $cantidad = (float) $valor;
    if (!is_finite($cantidad) || $cantidad <= 0) {
        throw new InvalidArgumentException('La cantidad debe ser un número positivo.');
    }
    return $cantidad;
}

function nombre_rol(string $rol): string
{
    return ['operador' => 'Operador', 'supervisor' => 'Supervisor', 'gerencia' => 'Gerencia'][$rol] ?? $rol;
}
