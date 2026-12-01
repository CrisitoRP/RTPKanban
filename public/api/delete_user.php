<?php
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';

header('Content-Type: application/json; charset=utf-8');

// ============================================================
// AUTORIZACIÓN: EXCLUSIVAMENTE SUPERADMIN
// ============================================================
$user = current_user();

if (!$user || $user['rol'] !== 'superadmin') {
    json_response([
        'error' => 'Acceso denegado. Solo SUPERADMIN.'
    ], 403);
}

$d = json_input();

$accion = $d['accion'] ?? 'check';

$id_usuario = filter_var(
    $d['id_usuario'] ?? 0,
    FILTER_VALIDATE_INT
);

if (!$id_usuario || $id_usuario <= 0) {
    json_response(['error' => 'ID de usuario inválido'], 400);
}

// No puede eliminarse a sí mismo
if ((int)$id_usuario === (int)$user['id_usuario']) {
    json_response(['error' => 'No puedes eliminarte a ti mismo'], 400);
}

if (!in_array($accion, ['check', 'eliminar', 'reasignar_eliminar'], true)) {
    json_response(['error' => 'Acción no válida'], 400);
}

// ============================================================
// CHECK: VER QUÉ IMPLICA ELIMINAR A ESTE USUARIO
// ============================================================
if ($accion === 'check') {

    // --------------------------------------------------------
    // Verificar existencia y estado del usuario
    // --------------------------------------------------------
    $stmt = db()->prepare("
        SELECT id_usuario, eliminado
        FROM gestion_usuarios
        WHERE id_usuario = ?
    ");
    $stmt->execute([$id_usuario]);
    $u = $stmt->fetch();

    if (!$u) {
        json_response(['error' => 'El usuario no existe'], 404);
    }

    if (!empty($u['eliminado'])) {
        json_response(['error' => 'El usuario ya está eliminado'], 400);
    }

    // Proyectos donde es responsable
    $stmt = db()->prepare("
        SELECT id_proyecto, nombre
        FROM gestion_proyectos
        WHERE id_responsable = ?
          AND eliminado = FALSE
          AND archivado = FALSE
    ");
    $stmt->execute([$id_usuario]);
    $proyectos_como_responsable = $stmt->fetchAll();

    // Actividades asignadas pendientes
    $stmt = db()->prepare("
        SELECT
            a.id_actividad,
            a.titulo,
            a.estado,
            a.id_proyecto,
            p.nombre AS proyecto
        FROM gestion_actividades a
        JOIN gestion_proyectos p
            ON p.id_proyecto = a.id_proyecto
        WHERE a.asignado_a = ?
          AND a.estado NOT IN ('completada')
          AND a.eliminada = FALSE
          AND a.archivada = FALSE
    ");
    $stmt->execute([$id_usuario]);
    $actividades_asignadas = $stmt->fetchAll();

    json_response([
        'ok' => true,
        'proyectos_como_responsable' => $proyectos_como_responsable,
        'actividades_asignadas' => $actividades_asignadas,
        'requiere_reasignacion' => count($actividades_asignadas) > 0,
        'requiere_nuevo_responsable' => count($proyectos_como_responsable) > 0
    ]);
}

// ============================================================
// ELIMINACIÓN FÍSICA
// ============================================================
if ($accion === 'eliminar' || $accion === 'reasignar_eliminar') {

    $pdo = db();

    try {

        $pdo->beginTransaction();

        // Bloquear el usuario que se pretende eliminar
        $stmt = $pdo->prepare("
            SELECT id_usuario, rol
            FROM gestion_usuarios
            WHERE id_usuario = ?
            FOR UPDATE
        ");
        $stmt->execute([$id_usuario]);
        $usuario_objetivo = $stmt->fetch();

        if (!$usuario_objetivo) {
            $pdo->rollBack();
            json_response(['error' => 'El usuario no existe'], 404);
        }

        // ====================================================
        // PROTEGER AL ÚLTIMO SUPERADMIN ACTIVO
        // ====================================================

        if ($usuario_objetivo['rol'] === 'superadmin') {

            // Bloqueo para evitar operaciones simultáneas
            $pdo->query("SELECT pg_advisory_xact_lock(82736491)");

            $stmt = $pdo->query("
                SELECT id_usuario
                FROM gestion_usuarios
                WHERE rol = 'superadmin'
                  AND activo = TRUE
                  AND eliminado = FALSE
                FOR UPDATE
            ");

            $superadmins = $stmt->fetchAll();

            if (
                count($superadmins) === 1 &&
                (int)$superadmins[0]['id_usuario'] === (int)$id_usuario
            ) {
                $pdo->rollBack();

                json_response([
                    'error' => 'No puedes eliminar al último SUPERADMIN activo del sistema.'
                ], 400);
            }
        }

        // ====================================================
        // PROCESAR REASIGNACIONES MANUALES
        // ====================================================

        if ($accion === 'reasignar_eliminar') {

            $reasignaciones = $d['reasignaciones'] ?? [];
            $nuevos_responsables = $d['nuevos_responsables'] ?? [];

            if (
                !is_array($reasignaciones) ||
                !is_array($nuevos_responsables)
            ) {
                throw new Exception('Datos de reasignación inválidos.');
            }

            // -------- Reasignar actividades --------
            foreach ($reasignaciones as $r) {

                if (!is_array($r)) {
                    throw new Exception('Reasignación de actividad inválida.');
                }

                $actividad = filter_var(
                    $r['id_actividad'] ?? 0,
                    FILTER_VALIDATE_INT
                );

                $nuevo = filter_var(
                    $r['id_usuario_nuevo'] ?? 0,
                    FILTER_VALIDATE_INT
                );

                if (!$actividad || !$nuevo || $actividad <= 0 || $nuevo <= 0) {
                    throw new Exception('Datos de reasignación de actividad inválidos.');
                }

                if ((int)$nuevo === (int)$id_usuario) {
                    throw new Exception('No puedes reasignar actividades al usuario que se eliminará.');
                }

                // Validar que el destinatario existe, está activo y no eliminado
                $stmt = $pdo->prepare("
                    SELECT id_usuario
                    FROM gestion_usuarios
                    WHERE id_usuario = ?
                      AND activo = TRUE
                      AND eliminado = FALSE
                ");
                $stmt->execute([$nuevo]);

                if (!$stmt->fetch()) {
                    throw new Exception('El destinatario de la actividad no existe o está inactivo.');
                }

                // Reasignar la actividad
                $stmt = $pdo->prepare("
                    UPDATE gestion_actividades
                    SET asignado_a = ?
                    WHERE id_actividad = ?
                      AND asignado_a = ?
                ");
                $stmt->execute([$nuevo, $actividad, $id_usuario]);

                if ($stmt->rowCount() === 0) {
                    throw new Exception(
                        "No se pudo reasignar la actividad $actividad: " .
                        "no existe o ya no pertenecía al usuario a eliminar."
                    );
                }
            }

            // -------- Reasignar proyectos --------
            foreach ($nuevos_responsables as $nr) {

                if (!is_array($nr)) {
                    throw new Exception('Reasignación de proyecto inválida.');
                }

                $proyecto = filter_var(
                    $nr['id_proyecto'] ?? 0,
                    FILTER_VALIDATE_INT
                );

                $nuevo = filter_var(
                    $nr['id_usuario_nuevo'] ?? 0,
                    FILTER_VALIDATE_INT
                );

                if (!$proyecto || !$nuevo || $proyecto <= 0 || $nuevo <= 0) {
                    throw new Exception('Datos de reasignación de proyecto inválidos.');
                }

                if ((int)$nuevo === (int)$id_usuario) {
                    throw new Exception('No puedes reasignar proyectos al usuario que se eliminará.');
                }

                // Validar que el nuevo responsable existe, está activo y no eliminado
                $stmt = $pdo->prepare("
                    SELECT id_usuario
                    FROM gestion_usuarios
                    WHERE id_usuario = ?
                      AND activo = TRUE
                      AND eliminado = FALSE
                ");
                $stmt->execute([$nuevo]);

                if (!$stmt->fetch()) {
                    throw new Exception('El nuevo responsable no existe o está inactivo.');
                }

                // Reasignar el proyecto
                $stmt = $pdo->prepare("
                    UPDATE gestion_proyectos
                    SET id_responsable = ?
                    WHERE id_proyecto = ?
                      AND id_responsable = ?
                ");
                $stmt->execute([$nuevo, $proyecto, $id_usuario]);

                if ($stmt->rowCount() === 0) {
                    throw new Exception(
                        "No se pudo reasignar el proyecto $proyecto: " .
                        "no existe o ya no pertenecía al usuario a eliminar."
                    );
                }

                // Agregar al nuevo responsable como miembro del proyecto
                $stmt = $pdo->prepare("
                    INSERT INTO gestion_miembros_proyecto
                        (id_proyecto, id_usuario, rol_miembro)
                    VALUES (?, ?, 'responsable')
                    ON CONFLICT (id_proyecto, id_usuario)
                    DO UPDATE SET rol_miembro = 'responsable'
                ");
                $stmt->execute([$proyecto, $nuevo]);
            }
        }

        // ====================================================
        // REASIGNACIÓN AUTOMÁTICA DE REFERENCIAS RESTANTES
        // ====================================================
        // Este bloque se ejecuta SOLO si quedaron referencias
        // huérfanas (porque el superadmin no las reasignó desde
        // el modal). En ese caso se asignan al superadmin actual
        // para no romper FKs, y se LOGUEA para auditoría.
        // ====================================================

        $id_superadmin = (int)$user['id_usuario'];

        // Actividades todavía asignadas al usuario eliminado
        $stmt = $pdo->prepare("
            UPDATE gestion_actividades
            SET asignado_a = ?
            WHERE asignado_a = ?
        ");
        $stmt->execute([$id_superadmin, $id_usuario]);

        if ($stmt->rowCount() > 0) {
            error_log(
                "delete_user.php: {$stmt->rowCount()} actividades reasignadas " .
                "automáticamente al superadmin {$id_superadmin} " .
                "(usuario eliminado: {$id_usuario})."
            );
        }

        // Proyectos todavía a cargo del usuario eliminado
        $stmt = $pdo->prepare("
            UPDATE gestion_proyectos
            SET id_responsable = ?
            WHERE id_responsable = ?
        ");
        $stmt->execute([$id_superadmin, $id_usuario]);

        if ($stmt->rowCount() > 0) {
            error_log(
                "delete_user.php: {$stmt->rowCount()} proyectos reasignados " .
                "automáticamente al superadmin {$id_superadmin} " .
                "(usuario eliminado: {$id_usuario})."
            );
        }

        // Creador de proyectos
        $pdo->prepare("
            UPDATE gestion_proyectos
            SET creado_por = ?
            WHERE creado_por = ?
        ")->execute([$id_superadmin, $id_usuario]);

        // Creador de actividades
        $pdo->prepare("
            UPDATE gestion_actividades
            SET creado_por = ?
            WHERE creado_por = ?
        ")->execute([$id_superadmin, $id_usuario]);

        // Referencias de actividades
        $campos_actividad = [
            'bloqueado_por',
            'desbloqueado_por',
            'enviada_revision_por',
            'aprobada_por',
            'archivada_por',
            'eliminada_por'
        ];

        foreach ($campos_actividad as $campo) {
            $pdo->prepare("
                UPDATE gestion_actividades
                SET $campo = ?
                WHERE $campo = ?
            ")->execute([$id_superadmin, $id_usuario]);
        }

        // Referencias de proyectos
        $campos_proyecto = [
            'archivado_por',
            'eliminado_por'
        ];

        foreach ($campos_proyecto as $campo) {
            $pdo->prepare("
                UPDATE gestion_proyectos
                SET $campo = ?
                WHERE $campo = ?
            ")->execute([$id_superadmin, $id_usuario]);
        }

        // Adjuntos
        $pdo->prepare("
            UPDATE gestion_adjuntos_actividad
            SET subido_por = ?
            WHERE subido_por = ?
        ")->execute([$id_superadmin, $id_usuario]);

        // Historial
        $pdo->prepare("
            UPDATE gestion_historial_actividad
            SET id_usuario = ?
            WHERE id_usuario = ?
        ")->execute([$id_superadmin, $id_usuario]);

        $pdo->prepare("
            UPDATE gestion_historial_bloqueos_actividad
            SET realizado_por = ?
            WHERE realizado_por = ?
        ")->execute([$id_superadmin, $id_usuario]);

        $pdo->prepare("
            UPDATE gestion_historial_estado_proyecto
            SET id_usuario = ?
            WHERE id_usuario = ?
        ")->execute([$id_superadmin, $id_usuario]);

        // Invitaciones
        $pdo->prepare("
            UPDATE gestion_invitaciones
            SET creado_por = ?
            WHERE creado_por = ?
        ")->execute([$id_superadmin, $id_usuario]);

        // ====================================================
        // ELIMINAR REGISTROS DEPENDIENTES
        // ====================================================

        $pdo->prepare("
            DELETE FROM gestion_miembros_proyecto
            WHERE id_usuario = ?
        ")->execute([$id_usuario]);

        $pdo->prepare("
            DELETE FROM gestion_comentarios_actividad
            WHERE id_usuario = ?
        ")->execute([$id_usuario]);

        $pdo->prepare("
            DELETE FROM gestion_notificaciones
            WHERE id_usuario = ?
        ")->execute([$id_usuario]);

        $pdo->prepare("
            DELETE FROM gestion_eventos_calendario
            WHERE id_usuario = ?
        ")->execute([$id_usuario]);

        // ====================================================
        // ELIMINACIÓN FÍSICA DEL USUARIO
        // ====================================================

        $stmt = $pdo->prepare("
            DELETE FROM gestion_usuarios
            WHERE id_usuario = ?
        ");
        $stmt->execute([$id_usuario]);

        if ($stmt->rowCount() !== 1) {
            throw new Exception('No fue posible eliminar el usuario.');
        }

        $pdo->commit();

        json_response([
            'ok' => true,
            'mensaje' => 'Usuario eliminado físicamente de la base de datos.'
        ]);

    } catch (Throwable $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log('delete_user.php: ' . $e->getMessage());

        json_response([
            'error' => 'No fue posible eliminar al usuario. La operación fue revertida. Detalle: ' . $e->getMessage()
        ], 500);
    }
}

json_response(['error' => 'Acción no válida'], 400);