<?php
/**
 * Lógica central de cambio de etapa de proyecto.
 * Sincroniza columna_manual + estado + bloqueado + historial en un solo lugar.
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/helpers.php';

function set_project_stage(int $id_proyecto, string $columna_manual, ?int $id_usuario = null, array $opciones = []): array
{
    $permitidos = ['sin_iniciar', 'en_curso', 'en_revision', 'finalizado', 'programado', 'bloqueado'];
    if (!in_array($columna_manual, $permitidos, true)) {
        return ['error' => 'Etapa inválida'];
    }

    $mapa_estado = [
        'sin_iniciar' => 'activo',
        'en_curso'    => 'activo',
        'en_revision' => 'en_revision',
        'finalizado'  => 'finalizado',
        'programado'  => 'activo',
        'bloqueado'   => 'detenido',
    ];

    $labels = [
        'sin_iniciar' => 'Sin iniciar',
        'en_curso'    => 'En curso',
        'en_revision' => 'En revisión',
        'finalizado'  => 'Finalizado',
        'programado'  => 'Programado',
        'bloqueado'   => 'Bloqueado',
    ];

    // 1. Obtener estado actual y el NOMBRE del proyecto (para la notificación)
    $stmt = db()->prepare("
        SELECT estado, porcentaje_avance, nombre
        FROM gestion_proyectos
        WHERE id_proyecto = ? AND eliminado = FALSE
    ");
    $stmt->execute([$id_proyecto]);
    $prev = $stmt->fetch();
    if (!$prev) return ['error' => 'Proyecto no encontrado'];

    $estado_anterior = $prev['estado'];
    $avance_anterior = $prev['porcentaje_avance'] ?? 0;
    $nombre_proyecto = $prev['nombre']; // ✅ Obtenemos el nombre
    $nuevo_estado    = $mapa_estado[$columna_manual];
    $label           = $labels[$columna_manual];

    $esBloqueado  = ($columna_manual === 'bloqueado');
    $esProgramado = ($columna_manual === 'programado');

    // 2. Actualizar el proyecto
    db()->prepare("
        UPDATE gestion_proyectos
        SET columna_manual = ?,
            estado = ?,
            bloqueado = ?,
            actualizado_en = NOW()
        WHERE id_proyecto = ?
    ")->execute([$columna_manual, $nuevo_estado, $esBloqueado ? 'true' : 'false', $id_proyecto]);

    // 3. Lógica de fechas y NOTIFICACIONES si es programado
    if ($esProgramado && !empty($opciones['fecha_apertura'])) {
        db()->prepare("
            UPDATE gestion_proyectos
            SET fecha_apertura = ?, abierto = FALSE, actualizado_en = NOW()
            WHERE id_proyecto = ?
        ")->execute([$opciones['fecha_apertura'], $id_proyecto]);

        // ✅ NUEVO: Notificar a los miembros actuales que el proyecto fue programado
        $stmtMiembros = db()->prepare("
            SELECT id_usuario FROM gestion_miembros_proyecto WHERE id_proyecto = ?
        ");
        $stmtMiembros->execute([$id_proyecto]);
        $miembros_actuales = $stmtMiembros->fetchAll(PDO::FETCH_COLUMN);

        $fecha_legible = date('d/m/Y h:i A', strtotime($opciones['fecha_apertura']));
        $nombre_admin  = $opciones['nombre_admin'] ?? 'Un administrador';

        if (!empty($miembros_actuales)) {
            foreach ($miembros_actuales as $id_u) {
                // No notificamos al administrador que lo está programando (opcional, pero buena práctica)
                if ($id_u == $id_usuario) continue;

                db()->prepare("
                    INSERT INTO gestion_notificaciones (id_usuario, id_proyecto, tipo, titulo, mensaje)
                    VALUES (?, ?, 'cambio_estado', ?, ?)
                ")->execute([
                    $id_u,
                    $id_proyecto,
                    'Proyecto programado',
                    $nombre_admin . ' ha programado la apertura del proyecto "' . $nombre_proyecto . '" para el día ' . $fecha_legible . '.'
                ]);
            }
        }
    } elseif (!$esProgramado && !$esBloqueado) {
        db()->prepare("
            UPDATE gestion_proyectos
            SET fecha_apertura = NULL, abierto = TRUE, actualizado_en = NOW()
            WHERE id_proyecto = ? AND fecha_apertura IS NOT NULL
        ")->execute([$id_proyecto]);
    }

    // 4. Historial
    $metadata = json_encode([
        'campo' => 'columna_manual',
        'valor_nuevo' => $columna_manual,
        'estado_anterior' => $estado_anterior,
        'estado_nuevo'    => $nuevo_estado,
    ], JSON_UNESCAPED_UNICODE);

    // Si fue programado, la descripción del historial es más específica
    $desc_historial = ($esProgramado && !empty($opciones['fecha_apertura'])) 
        ? 'Proyecto programado para apertura el: ' . date('d/m/Y H:i', strtotime($opciones['fecha_apertura']))
        : 'Cambió el estado del proyecto a: ' . $label;

    try {
        db()->prepare("
            INSERT INTO gestion_historial_proyecto
                (id_proyecto, id_usuario, tipo, accion, descripcion, metadata, creado_en)
            VALUES (?, ?, 'edicion', ?, ?, ?::jsonb, NOW())
        ")->execute([
            $id_proyecto, $id_usuario,
            'Estado del proyecto actualizado',
            $desc_historial,
            $metadata,
        ]);
    } catch (Throwable $e) {
        error_log('set_project_stage historial_proyecto: ' . $e->getMessage());
    }

    if ($estado_anterior !== $nuevo_estado) {
        try {
            db()->prepare("
                INSERT INTO gestion_historial_estado_proyecto
                    (id_proyecto, id_usuario, estado_anterior, estado_nuevo,
                     avance_anterior, avance_nuevo, comentario, creado_en)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ")->execute([
                $id_proyecto, $id_usuario,
                $estado_anterior, $nuevo_estado,
                $avance_anterior, $avance_anterior,
                'Cambio manual de etapa a: ' . $label,
            ]);
        } catch (Throwable $e) {
            error_log('set_project_stage historial_estado: ' . $e->getMessage());
        }
    }

    return ['ok' => true, 'label' => $label, 'estado' => $nuevo_estado];
}

/**
 * Cambia el estado de una actividad y registra historial.
 */
function set_activity_status(int $id_actividad, string $nuevo_estado, array $user, array $opciones = []): array
{
    $permitidos = ['por_hacer', 'en_curso', 'en_revision', 'programado', 'completada', 'bloqueado'];
    if (!in_array($nuevo_estado, $permitidos, true)) {
        return ['error' => 'Estado inválido'];
    }

    $stmt = db()->prepare("
        SELECT a.id_actividad, a.estado AS estado_anterior, a.id_proyecto, a.motivo_bloqueo,
               p.bloqueado AS proyecto_bloqueado, p.archivado AS proyecto_archivado,
               p.fecha_apertura AS proyecto_fecha_apertura
        FROM gestion_actividades a
        JOIN gestion_proyectos p ON p.id_proyecto = a.id_proyecto
        WHERE a.id_actividad = ? AND a.eliminada = FALSE AND p.eliminado = FALSE
    ");
    $stmt->execute([$id_actividad]);
    $act = $stmt->fetch();

    if (!$act) return ['error' => 'Actividad no encontrada'];
    if (!can_access_project($user, $act['id_proyecto'])) return ['error' => 'Sin acceso al proyecto'];
    if (!empty($act['proyecto_archivado'])) return ['error' => 'El proyecto está archivado'];
    if (!empty($act['proyecto_bloqueado']) && $nuevo_estado !== 'bloqueado') return ['error' => 'El proyecto está bloqueado'];
    if (!empty($act['proyecto_fecha_apertura']) && strtotime($act['proyecto_fecha_apertura']) > time()) {
        return ['error' => 'El proyecto aún no se ha abierto'];
    }

    $esAdmin = ($user['rol'] === 'administrador');
    $esResponsable = ($user['rol'] === 'responsable');

    if (!$esAdmin && !$esResponsable) return ['error' => 'Sin permisos'];
    if ($nuevo_estado === 'bloqueado' && !$esAdmin) return ['error' => 'Solo el administrador puede bloquear actividades'];
    if ($act['estado_anterior'] === 'bloqueado' && !$esAdmin) return ['error' => 'Solo el administrador puede mover una actividad bloqueada'];

    if ($nuevo_estado === 'bloqueado') {
        $motivo = $opciones['motivo'] ?? 'Sin motivo especificado';
        db()->prepare("
            UPDATE gestion_actividades
            SET estado_antes_bloqueo = estado,
                estado = 'bloqueado',
                bloqueado_en = NOW(),
                bloqueado_por = ?,
                motivo_bloqueo = ?,
                actualizado_en = NOW()
            WHERE id_actividad = ?
        ")->execute([$user['id_usuario'], $motivo, $id_actividad]);
    } elseif ($act['estado_anterior'] === 'bloqueado') {
        db()->prepare("
            UPDATE gestion_actividades
            SET estado = ?,
                estado_antes_bloqueo = NULL,
                desbloqueado_en = NOW(),
                desbloqueado_por = ?,
                motivo_bloqueo = NULL,
                bloqueado_en = NULL,
                bloqueado_por = NULL,
                actualizado_en = NOW()
            WHERE id_actividad = ?
        ")->execute([$nuevo_estado, $user['id_usuario'], $id_actividad]);
    } else {
        db()->prepare("
            UPDATE gestion_actividades
            SET estado = ?, actualizado_en = NOW()
            WHERE id_actividad = ?
        ")->execute([$nuevo_estado, $id_actividad]);
    }

    try {
        db()->prepare("
            INSERT INTO gestion_historial_actividad
                (id_actividad, id_usuario, accion, valor_anterior, valor_nuevo, creado_en)
            VALUES (?, ?, 'cambio_estado', ?, ?, NOW())
        ")->execute([$id_actividad, $user['id_usuario'], $act['estado_anterior'], $nuevo_estado]);
    } catch (Throwable $e) {
        error_log('set_activity_status historial: ' . $e->getMessage());
    }

    recalcular_estado_proyecto((int)$act['id_proyecto'], (int)$user['id_usuario']);

    return ['ok' => true, 'estado' => $nuevo_estado];
}

/**
 * Recalcula el % de avance y el estado del proyecto.
 */
function recalcular_estado_proyecto(int $id_proyecto, ?int $id_usuario = null): ?array
{
    $db = db();

    $stmt = $db->prepare("
        SELECT columna_manual, bloqueado, archivado, estado AS estado_actual,
               porcentaje_avance AS avance_actual
        FROM gestion_proyectos
        WHERE id_proyecto = ? AND eliminado = FALSE
    ");
    $stmt->execute([$id_proyecto]);
    $p = $stmt->fetch();
    if (!$p) return null;

    $tiene_columna_manual = !empty($p['columna_manual']);
    $esta_bloqueado       = !empty($p['bloqueado']);
    $esta_archivado       = !empty($p['archivado']);
    $estado_actual        = (string)($p['estado_actual'] ?? '');

    $pct = recalcular_avance_proyecto($id_proyecto);

    $stmt = $db->prepare("
        SELECT estado FROM gestion_actividades
        WHERE id_proyecto = ? AND archivada = FALSE AND eliminada = FALSE
    ");
    $stmt->execute([$id_proyecto]);
    $estados = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($estados)) {
        $nuevo = 'sin_iniciar';
    } elseif (!array_diff($estados, ['completada'])) {
        $nuevo = 'finalizado';
    } elseif (in_array('en_revision', $estados, true)) {
        $nuevo = 'en_revision';
    } elseif (in_array('en_curso', $estados, true)) {
        $nuevo = 'en_curso';
    } elseif ($pct > 0) {
        $nuevo = 'en_curso';
    } else {
        $nuevo = 'sin_iniciar';
    }

    $mapa_estado_enum = [
        'sin_iniciar' => 'activo',
        'en_curso'    => 'activo',
        'en_revision' => 'en_revision',
        'finalizado'  => 'finalizado',
    ];
    $estado_enum = $mapa_estado_enum[$nuevo] ?? 'activo';

    $estado_cambia = ((string)$estado_actual !== (string)$estado_enum);

    // REGLA A: 100% → forzar finalizado
    if ($nuevo === 'finalizado' && !$esta_bloqueado && !$esta_archivado) {
        if ((string)$estado_actual !== 'finalizado' || $tiene_columna_manual) {
            $db->prepare("
                UPDATE gestion_proyectos
                SET estado = 'finalizado', columna_manual = NULL, actualizado_en = NOW()
                WHERE id_proyecto = ?
            ")->execute([$id_proyecto]);

            try {
                $db->prepare("
                    INSERT INTO gestion_historial_estado_proyecto
                        (id_proyecto, id_usuario, estado_anterior, estado_nuevo,
                         avance_anterior, avance_nuevo, comentario, creado_en)
                    VALUES (?, ?, ?, 'finalizado', ?, ?, ?, NOW())
                ")->execute([
                    $id_proyecto, $id_usuario, $estado_actual,
                    (float)$p['avance_actual'], (float)$pct,
                    'Proyecto finalizado automáticamente al completarse todas las actividades',
                ]);
            } catch (Throwable $e) { error_log('recalcular (A): ' . $e->getMessage()); }
        }
        return ['estado' => 'finalizado', 'porcentaje_avance' => (float)$pct];
    }

    // REGLA B: <100% con columna_manual → respetar
    if ($tiene_columna_manual) {
        return ['estado' => $nuevo, 'porcentaje_avance' => (float)$pct];
    }

    // REGLA C: <100% sin manual → actualizar
    if ($esta_bloqueado || $esta_archivado) {
        return ['estado' => $nuevo, 'porcentaje_avance' => (float)$pct];
    }

    // REGLA D: no tocar 'detenido'
    if ($estado_actual === 'detenido') {
        return ['estado' => $nuevo, 'porcentaje_avance' => (float)$pct];
    }

    if ($estado_cambia) {
        $db->prepare("
            UPDATE gestion_proyectos SET estado = ?, actualizado_en = NOW() WHERE id_proyecto = ?
        ")->execute([$estado_enum, $id_proyecto]);

        try {
            $db->prepare("
                INSERT INTO gestion_historial_estado_proyecto
                    (id_proyecto, id_usuario, estado_anterior, estado_nuevo,
                     avance_anterior, avance_nuevo, comentario, creado_en)
                VALUES (?, ?, ?, ?, ?, ?, ?, NOW())
            ")->execute([
                $id_proyecto, $id_usuario, $estado_actual, $estado_enum,
                (float)$p['avance_actual'], (float)$pct,
                'Estado recalculado automáticamente desde actividades (' . $nuevo . ')',
            ]);
        } catch (Throwable $e) { error_log('recalcular (C): ' . $e->getMessage()); }
    }

    return ['estado' => $nuevo, 'porcentaje_avance' => (float)$pct];
}