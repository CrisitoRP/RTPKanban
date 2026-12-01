<?php
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';

// ============================================================
// AUTORIZACIÓN: EXCLUSIVAMENTE SUPERADMIN
// ============================================================
$user = current_user();

if (!$user || $user['rol'] !== 'superadmin') {
    json_response([
        'error' => 'Acceso denegado. Solo SUPERADMIN puede consultar usuarios.'
    ], 403);
}

try {

    // ========================================================
    // CONSULTAR USUARIOS DISPONIBLES PARA REASIGNACIÓN
    // ========================================================
    // Se incluyen todos los usuarios NO eliminados (activos e
    // inactivos) para que el superadmin siempre tenga candidatos
    // al reasignar actividades/proyectos antes de eliminar.
    // ========================================================
    $stmt = db()->prepare("
        SELECT
            id_usuario,
            nombre_completo,
            nombre_usuario,
            correo,
            rol,
            activo,
            actividades_finalizadas
        FROM gestion_usuarios
        WHERE eliminado = FALSE
        ORDER BY nombre_completo ASC
    ");

    $stmt->execute();

    $usuarios = $stmt->fetchAll(PDO::FETCH_ASSOC);

    json_response([
        'ok' => true,
        'usuarios' => $usuarios
    ]);

} catch (PDOException $e) {

    error_log('list_users.php: ' . $e->getMessage());

    json_response([
        'error' => 'No fue posible consultar los usuarios.'
    ], 500);
}