<?php
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/rut_validator.php';
session_start(['use_strict_mode' => 1, 'cookie_httponly' => true, 'cookie_samesite' => 'Lax',
    'cookie_secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);

const MODULOS = [
    'inventario' => 'Inventario', 'comparar' => 'Comparar', 'maestro' => 'Maestro de repuestos',
    'movimientos' => 'Movimientos de stock', 'activos' => 'Activos', 'satisfaccion' => 'Satisfacción'
];

function h($valor): string {
    return htmlspecialchars((string)$valor, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function login(string $rut, string $clave): bool {
    global $conn;
    if (!validar_rut($rut)) return false;
    $st = $conn->prepare('SELECT id, rut, nombre, apellido, rol, clave FROM users WHERE rut=?');
    $st->execute([limpiar_rut($rut)]);
    $user = $st->get_result()->fetch_assoc();
    if (!$user || !password_verify($clave, $user['clave'])) return false;
    session_regenerate_id(true);
    unset($user['clave']);
    $_SESSION = ['user' => $user];
    return true;
}

function require_login(): void {
    global $conn;
    static $cargado = false;
    if ($cargado) return;
    if (isset($_SESSION['user']['id'])) {
        $st = $conn->prepare('SELECT id,rut,nombre,apellido,rol FROM users WHERE id=?');
        $st->execute([$_SESSION['user']['id']]);
        $user = $st->get_result()->fetch_assoc();
        if ($user) {
            $_SESSION['user'] = $user;
            $st = $conn->prepare('SELECT permission FROM user_permissions WHERE user_id=?');
            $st->execute([$user['id']]);
            $_SESSION['permisos'] = array_column($st->get_result()->fetch_all(MYSQLI_ASSOC), 'permission');
            $cargado = true;
            return;
        }
    }
    $_SESSION = [];
    header('Location: index.php');
    exit;
}

function permitido(string $modulo): bool {
    return $_SESSION['user']['rol'] === 'ADMIN'
        || (isset(MODULOS[$modulo]) && in_array($modulo, $_SESSION['permisos'], true));
}

function exigir_permiso(string $modulo): void {
    require_login();
    if (!permitido($modulo)) {
        http_response_code(403);
        exit('Tu cuenta no tiene permiso para esta operación.');
    }
}

function csrf_campo(): string {
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}

function verificar_post(): void {
    if (!$_POST && !$_FILES && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0
        && str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data')) {
        http_response_code(413);
        exit('PHP no recibió los archivos. Reduce el tamaño del envío o revisa post_max_size.');
    }
    if (!isset($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
        http_response_code(403);
        exit('La solicitud expiró. Abre nuevamente el formulario.');
    }
}
