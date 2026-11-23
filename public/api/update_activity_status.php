<?php
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';
require_once __DIR__ . '/../../src/project_state.php';
require_login();

header('Content-Type: application/json; charset=utf-8');

$user = current_user();
$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data)) { echo json_encode(['error' => 'JSON inválido']); exit; }

$id_actividad = $data['id_actividad'] ?? null;
$nuevo_estado = $data['estado'] ?? null;
$motivo       = $data['motivo'] ?? null;

if (!$id_actividad || !$nuevo_estado) { echo json_encode(['error' => 'Parámetros inválidos']); exit; }

// 🚨 PROTECCIÓN: Si es responsable, solo puede mover sus propias actividades
if ($user['rol'] === 'responsable') {
    $stmtPerm = db()->prepare("
        SELECT 1 FROM gestion_actividades_responsables 
        WHERE id_actividad = ? AND id_usuario = ?
        UNION
        SELECT 1 FROM gestion_actividades WHERE id_actividad = ? AND asignado_a = ?
    ");
    $stmtPerm->execute([$id_actividad, $user['id_usuario'], $id_actividad, $user['id_usuario']]);
    $es_suyo = $stmtPerm->fetch();
    
    if (!$es_suyo) {
        echo json_encode(['error' => 'No tienes permiso para mover esta actividad porque no está asignada a ti.']);
        exit;
    }
}

// Obtener información antes de actualizar para la notificación
$stmtInfo = db()->prepare("
    SELECT a.id_proyecto, a.titulo, p.nombre AS proyecto_nombre, p.creado_por 
    FROM gestion_actividades a
    JOIN gestion_proyectos p ON p.id_proyecto = a.id_proyecto
    WHERE a.id_actividad = ?
");
$stmtInfo->execute([$id_actividad]);
$infoAct = $stmtInfo->fetch();

// Ejecutar el cambio de estado
$resultado = set_activity_status((int)$id_actividad, $nuevo_estado, $user, ['motivo' => $motivo]);

if (isset($resultado['error'])) {
    echo json_encode(['error' => $resultado['error']]);
    exit;
}

// ✅ NUEVO: Notificar al administrador si la actividad pasa a "En Revisión"
if ($nuevo_estado === 'en_revision' && $infoAct) {
    try {
        $id_admin = (int)$infoAct['creado_por'];
        
        // Solo notificar si el admin no es el mismo usuario que movió la tarjeta
        if ($id_admin && $id_admin != $user['id_usuario']) {
            db()->prepare("
                INSERT INTO gestion_notificaciones (id_usuario, id_proyecto, id_actividad, tipo, titulo, mensaje)
                VALUES (?, ?, ?, 'cambio_estado', 'Actividad en revisión', ?)
            ")->execute([
                $id_admin,
                (int)$infoAct['id_proyecto'],
                (int)$id_actividad,
                $user['nombre_completo'] . ' ha movido la actividad "' . $infoAct['titulo'] . '" del proyecto "' . $infoAct['proyecto_nombre'] . '" a En Revisión. Requiere tu aprobación.'
            ]);
        }
    } catch (Throwable $e) {
        error_log('Error al notificar revisión: ' . $e->getMessage());
    }
}

// ============================================================
// ✅ NUEVO: AUTO-FINALIZACIÓN DEL PROYECTO
// Si TODAS las actividades del proyecto están en 'completada',
// el proyecto se mueve automáticamente a 'finalizado'.
// ============================================================
$proyecto_finalizado = false;

if ($nuevo_estado === 'completada' && $infoAct) {
    try {
        $id_proyecto = (int)$infoAct['id_proyecto'];

        $stmtCount = db()->prepare("
            SELECT 
                COUNT(*) AS total,
                SUM(CASE WHEN estado = 'completada' THEN 1 ELSE 0 END) AS completadas
            FROM gestion_actividades
            WHERE id_proyecto = ? AND archivada = FALSE AND eliminada = FALSE
        ");
        $stmtCount->execute([$id_proyecto]);
        $rowCount = $stmtCount->fetch();

        $total      = (int)($rowCount['total'] ?? 0);
        $completadas = (int)($rowCount['completadas'] ?? 0);

        if ($total > 0 && $total === $completadas) {
            // Mover el proyecto a finalizado
            $stmtUpd = db()->prepare("
                UPDATE gestion_proyectos
                SET columna_manual = 'finalizado',
                    estado = 'finalizado',
                    porcentaje_avance = 100
                WHERE id_proyecto = ?
                  AND (columna_manual IS NULL OR columna_manual <> 'finalizado')
            ");
            $stmtUpd->execute([$id_proyecto]);

            if ($stmtUpd->rowCount() > 0) {
                $proyecto_finalizado = true;

                // Notificar al creador del proyecto (si no es el mismo usuario que movió la actividad)
                try {
                    $id_admin = (int)$infoAct['creado_por'];
                    if ($id_admin && $id_admin != $user['id_usuario']) {
                        db()->prepare("
                            INSERT INTO gestion_notificaciones (id_usuario, id_proyecto, id_actividad, tipo, titulo, mensaje)
                            VALUES (?, ?, ?, 'proyecto_finalizado', 'Proyecto finalizado', ?)
                        ")->execute([
                            $id_admin,
                            $id_proyecto,
                            (int)$id_actividad,
                            'Todas las actividades del proyecto "' . $infoAct['proyecto_nombre'] . '" están completadas. El proyecto se movió automáticamente a Finalizado.'
                        ]);
                    }
                } catch (Throwable $e) {
                    error_log('Error al notificar proyecto finalizado: ' . $e->getMessage());
                }
            }
        }
    } catch (Throwable $e) {
        error_log('Error en auto-finalización de proyecto: ' . $e->getMessage());
    }
}

echo json_encode([
    'ok'                  => true,
    'estado'              => $resultado['estado'],
    'proyecto_finalizado' => $proyecto_finalizado,
]);