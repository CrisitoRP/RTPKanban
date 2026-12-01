
<?php
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';

// ============================================================
// AUTORIZACIÓN: EXCLUSIVAMENTE SUPERADMIN
// ============================================================
$user = current_user();

if (!$user || $user['rol'] !== 'superadmin') {
    json_response([
        'error' => 'Acceso denegado. Solo SUPERADMIN puede realizar esta acción.'
    ], 403);
}

// ============================================================
// RECIBIR DATOS
// ============================================================
$d = json_input();

$id_usuario = filter_var(
    $d['id_usuario'] ?? 0,
    FILTER_VALIDATE_INT
);

$accion = $d['accion'] ?? 'finalizar';

if (!$id_usuario || $id_usuario <= 0) {
    json_response(['error' => 'ID de usuario inválido'], 400);
}

if (!in_array($accion, ['finalizar', 'reactivar'], true)) {
    json_response(['error' => 'Acción no válida'], 400);
}

// No modificar la propia cuenta
if ((int)$id_usuario === (int)$user['id_usuario']) {
    json_response([
        'error' => 'No puedes finalizar ni reactivar tu propia cuenta desde este panel.'
    ], 400);
}

try {

    // ========================================================
    // VERIFICAR QUE EL USUARIO EXISTA
    // ========================================================
    $stmt = db()->prepare("
        SELECT id_usuario
        FROM gestion_usuarios
        WHERE id_usuario = ?
    ");

    $stmt->execute([$id_usuario]);

    if (!$stmt->fetch()) {
        json_response(['error' => 'El usuario no existe'], 404);
    }

    // ========================================================
    // FINALIZAR USUARIO
    // ========================================================
    if ($accion === 'finalizar') {

        db()->prepare("
            UPDATE gestion_usuarios
            SET actividades_finalizadas = TRUE,
                actividades_finalizadas_en = NOW()
            WHERE id_usuario = ?
        ")->execute([$id_usuario]);

    }

    // ========================================================
    // REACTIVAR USUARIO
    // ========================================================
    else {

        db()->prepare("
            UPDATE gestion_usuarios
            SET actividades_finalizadas = FALSE,
                actividades_finalizadas_en = NULL
            WHERE id_usuario = ?
        ")->execute([$id_usuario]);

    }

    json_response([
        'ok' => true,
        'mensaje' => $accion === 'finalizar'
            ? 'Usuario finalizado correctamente'
            : 'Usuario reactivado correctamente'
    ]);

} catch (PDOException $e) {

    error_log('finalize_user.php: ' . $e->getMessage());

    json_response([
        'error' => 'No fue posible actualizar el estado del usuario.'
    ], 500);
}
