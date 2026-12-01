
<?php
require_once __DIR__ . '/db.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Devuelve el usuario logueado o null.
 * Consulta la base de datos en cada llamada para detectar
 * cambios de rol, desactivaciones o eliminaciones.
 */
function current_user() {
    if (empty($_SESSION['id_usuario'])) {
        return null;
    }

    $stmt = db()->prepare("
        SELECT *
        FROM gestion_usuarios
        WHERE id_usuario = ?
          AND activo = TRUE
          AND eliminado = FALSE
    ");

    $stmt->execute([$_SESSION['id_usuario']]);

    return $stmt->fetch() ?: null;
}

/**
 * Determina si el usuario es superadministrador.
 */
function is_superadmin() {
    $u = current_user();

    return $u && $u['rol'] === 'superadmin';
}

/**
 * Rutas permitidas para el superadministrador.
 */
function superadmin_allowed_routes() {
    return [
        'admin_users.php',
        'login.php',
        'logout.php',

        // API de Gestión de usuarios
        'create_user.php',
        'delete_user.php',
        'list_users.php',
        'finalize_user.php',
        'update_user_role.php'
    ];
}

/**
 * Exige que haya sesión iniciada.
 */
function require_login() {
    $u = current_user();

    if (!$u) {
        header('Location: login.php');
        exit;
    }

    // El superadmin solamente puede utilizar
    // Gestión de usuarios y sus endpoints autorizados.
    if ($u['rol'] === 'superadmin') {
        $pagina = basename($_SERVER['SCRIPT_NAME'] ?? '');

        if (!in_array($pagina, superadmin_allowed_routes(), true)) {
            header('Location: admin_users.php');
            exit;
        }
    }
}

/**
 * Exige uno de los roles indicados.
 */
function require_role(array $roles) {
    require_login();

    $u = current_user();

    if (!$u || !in_array($u['rol'], $roles, true)) {
        http_response_code(403);
        exit('Acceso denegado');
    }
}

/**
 * Exige acceso exclusivo de superadministrador.
 */
function require_superadmin() {
    require_login();

    if (!is_superadmin()) {
        http_response_code(403);
        exit('Acceso exclusivo para superadministradores');
    }
}

/**
 * Intenta iniciar sesión con correo y contraseña.
 */
function login($correo, $contrasena) {
    $stmt = db()->prepare("
        SELECT *
        FROM gestion_usuarios
        WHERE correo = ?
          AND activo = TRUE
          AND eliminado = FALSE
    ");

    $stmt->execute([$correo]);

    $u = $stmt->fetch();

    if ($u && password_verify($contrasena, $u['hash_contrasena'])) {

        session_regenerate_id(true);

        $_SESSION['id_usuario'] = $u['id_usuario'];

        db()->prepare("
            UPDATE gestion_usuarios
            SET ultimo_acceso = CURRENT_TIMESTAMP
            WHERE id_usuario = ?
        ")->execute([$u['id_usuario']]);

        return true;
    }

    return false;
}

/**
 * Cierra la sesión.
 */
function logout() {
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();

        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}
