
<?php
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';

header('Content-Type: application/json; charset=utf-8');

// Solo el superadmin puede cambiar roles.
require_superadmin();

function responder($ok, $mensaje, $codigo = 200) {
    http_response_code($codigo);
    echo json_encode([
        'ok' => $ok,
        'mensaje' => $mensaje
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    responder(false, 'Método no permitido.', 405);
}

// Recibir JSON.
$datos = json_decode(file_get_contents('php://input'), true);

if (!is_array($datos)) {
    responder(false, 'Solicitud JSON inválida.', 400);
}

$idUsuario = filter_var(
    $datos['id_usuario'] ?? $datos['usuario_id'] ?? null,
    FILTER_VALIDATE_INT
);

$nuevoRol = trim($datos['rol'] ?? $datos['nuevo_rol'] ?? '');

$rolesPermitidos = [
    'superadmin',
    'administrador',
    'responsable',
    'visualizador'
];

if (!$idUsuario || $idUsuario <= 0) {
    responder(false, 'ID de usuario inválido.', 400);
}

if (!in_array($nuevoRol, $rolesPermitidos, true)) {
    responder(false, 'El rol seleccionado no es válido.', 400);
}

$usuarioActual = current_user();

if (!$usuarioActual) {
    responder(false, 'Sesión no válida.', 401);
}

// Evitar que el superadmin cambie accidentalmente su propio rol.
if ((int)$usuarioActual['id_usuario'] === (int)$idUsuario) {
    responder(false, 'No puedes cambiar tu propio rol.', 403);
}

$pdo = db();

try {
    $pdo->beginTransaction();

    // Serializa los cambios de rol para proteger al último superadmin.
    $pdo->query("SELECT pg_advisory_xact_lock(82736491)");

    $stmt = $pdo->prepare("
        SELECT id_usuario, rol, activo, eliminado
        FROM gestion_usuarios
        WHERE id_usuario = ?
        FOR UPDATE
    ");
    $stmt->execute([$idUsuario]);

    $usuarioObjetivo = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$usuarioObjetivo) {
        $pdo->rollBack();
        responder(false, 'El usuario no existe.', 404);
    }

    $rolAnterior = $usuarioObjetivo['rol'];

    if ($rolAnterior === $nuevoRol) {
        $pdo->commit();
        responder(true, 'El usuario ya tiene ese rol.');
    }

    // No permitir quitar el rol al último superadmin activo.
    if (
        $rolAnterior === 'superadmin' &&
        $nuevoRol !== 'superadmin' &&
        $usuarioObjetivo['activo'] &&
        !$usuarioObjetivo['eliminado']
    ) {
        $stmt = $pdo->query("
            SELECT COUNT(*)
            FROM gestion_usuarios
            WHERE rol = 'superadmin'
              AND activo = TRUE
              AND eliminado = FALSE
        ");

        $totalSuperadmins = (int)$stmt->fetchColumn();

        if ($totalSuperadmins <= 1) {
            $pdo->rollBack();
            responder(
                false,
                'No puedes quitar el rol al último superadmin activo.',
                409
            );
        }
    }

    $stmt = $pdo->prepare("
        UPDATE gestion_usuarios
        SET rol = ?,
            actualizado_en = CURRENT_TIMESTAMP
        WHERE id_usuario = ?
    ");

    $stmt->execute([$nuevoRol, $idUsuario]);

    $pdo->commit();

    responder(true, 'Rol actualizado correctamente.');

} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('Error al actualizar rol: ' . $e->getMessage());

    responder(false, 'Ocurrió un error al actualizar el rol.', 500);
}
