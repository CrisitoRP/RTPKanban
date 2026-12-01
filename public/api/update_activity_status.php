<?php
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';

$user = current_user();
if (!$user) json_response(['error' => 'No autenticado'], 401);

$d = json_input();
$id_actividad    = $d['id_actividad'] ?? 0;
$nuevo_estado    = $d['estado'] ?? '';
$forzar_guardado = !empty($d['forzar_guardado']);

if (!$id_actividad || !$nuevo_estado) {
    json_response(['error' => 'Datos incompletos'], 400);
}

if (!in_array($nuevo_estado, ['por_hacer','en_curso','en_revision','programado','completada','bloqueado'], true)) {
    json_response(['error' => 'Estado no válido'], 400);
}

// Info de la actividad + proyecto
$stmt = db()->prepare("
    SELECT a.id_proyecto, a.estado, a.titulo, a.creado_por,
           p.nombre AS proyecto_nombre, p.columna_manual, p.columna_fijada_manualmente
    FROM gestion_actividades a
    JOIN gestion_proyectos p ON p.id_proyecto = a.id_proyecto
    WHERE a.id_actividad = ? AND a.eliminada = FALSE
");
$stmt->execute([$id_actividad]);
$infoAct = $stmt->fetch();

if (!$infoAct) json_response(['error' => 'Actividad no encontrada'], 404);

// Permisos básicos
if ($user['rol'] === 'visualizador') {
    json_response(['error' => 'Sin permisos para cambiar el estado'], 403);
}
if (!can_access_project($user, $infoAct['id_proyecto'])) {
    json_response(['error' => 'Sin acceso al proyecto'], 403);
}

// 🔒 Proyecto bloqueado
bloquear_si_proyecto_bloqueado($infoAct['id_proyecto']);

// Si ya está en ese estado, no hacer nada
if ($infoAct['estado'] === $nuevo_estado) {
    json_response([
        'ok'              => true,
        'estado'          => $nuevo_estado,
        'nombre_proyecto' => $infoAct['proyecto_nombre'] ?? null,
    ]);
}

// ============================================================
// 🛑 PASO 1: SIMULACIÓN DE JERARQUÍA (ANTES de guardar nada)
// ============================================================
$stmtConteo = db()->prepare("
    SELECT estado, COUNT(*) AS cnt
    FROM gestion_actividades
    WHERE id_proyecto = ? AND archivada = FALSE AND eliminada = FALSE
    GROUP BY estado
");
$stmtConteo->execute([$infoAct['id_proyecto']]);
$conteo = [];
foreach ($stmtConteo->fetchAll() as $r) {
    $conteo[$r['estado']] = (int)$r['cnt'];
}

// Simular el nuevo estado (la actividad cambiaría al nuevo estado)
$conteo[$infoAct['estado']] = max(0, ($conteo[$infoAct['estado']] ?? 0) - 1);
$conteo[$nuevo_estado]      = ($conteo[$nuevo_estado] ?? 0) + 1;

$total = array_sum($conteo);
$nuevo_estado_jerarquia = null;
if ($total > 0) {
    if (!empty($conteo['en_revision'])) {
        $nuevo_estado_jerarquia = 'en_revision';
    } elseif (!empty($conteo['en_curso'])) {
        $nuevo_estado_jerarquia = 'en_curso';
    } elseif (!empty($conteo['por_hacer'])) {
        $nuevo_estado_jerarquia = 'sin_iniciar';
    } elseif (!empty($conteo['programado'])) {
        $nuevo_estado_jerarquia = 'programado';
    } elseif (!empty($conteo['bloqueado'])) {
        $nuevo_estado_jerarquia = 'bloqueado';
    } elseif (($conteo['completada'] ?? 0) === $total) {
        $nuevo_estado_jerarquia = 'finalizado';
    }
}

// Si el proyecto está fijado manualmente y la jerarquía quiere moverlo → pedir confirmación
if (
    !$forzar_guardado
    && !empty($infoAct['columna_fijada_manualmente'])
    && $nuevo_estado_jerarquia !== null
    && $infoAct['columna_manual'] !== $nuevo_estado_jerarquia
) {
    $nombre = '';
    $stmtFij = db()->prepare("
        SELECT u.nombre_completo
        FROM gestion_proyectos p
        LEFT JOIN gestion_usuarios u ON u.id_usuario = p.fijada_por_usuario_id
        WHERE p.id_proyecto = ?
    ");
    $stmtFij->execute([$infoAct['id_proyecto']]);
    $rowFij = $stmtFij->fetch();
    $nombre = $rowFij['nombre_completo'] ?? '';

    // 🛑 DETENEMOS LA EJECUCIÓN AQUÍ Y DEVOLVEMOS EL AVISO PARA EL MODAL B
    json_response([
        'ok'                    => true,
        'requiere_confirmacion' => true,
        'modal'                 => 'B',
        'columna_actual'        => $infoAct['columna_manual'],
        'columna_nueva'         => $nuevo_estado_jerarquia,
        'fijada_por_nombre'     => $nombre,
        'id_proyecto'           => (int)$infoAct['id_proyecto'],
        'nombre_proyecto'       => $infoAct['proyecto_nombre'] ?? null,
    ]);
    return;
}

// ============================================================
// ✅ PASO 2: APLICAR EL CAMBIO (Solo si no hay conflicto o si se forzó)
// ============================================================
try {
    if ($nuevo_estado === 'bloqueado') {
        db()->prepare("
            UPDATE gestion_actividades
            SET estado = ?, estado_antes_bloqueo = ?, actualizado_en = NOW()
            WHERE id_actividad = ?
        ")->execute([$nuevo_estado, $infoAct['estado'], $id_actividad]);
    } else {
        db()->prepare("
            UPDATE gestion_actividades
            SET estado = ?, actualizado_en = NOW()
            WHERE id_actividad = ?
        ")->execute([$nuevo_estado, $id_actividad]);
    }

    registrar_historial(
        $infoAct['id_proyecto'],
        'edicion',
        'actividad_estado_cambiado',
        'La actividad "' . $infoAct['titulo'] . '" cambió de estado de "' . status_label($infoAct['estado']) . '" a "' . status_label($nuevo_estado) . '"',
        [
            'id_actividad' => $id_actividad,
            'anterior'     => $infoAct['estado'],
            'nuevo'        => $nuevo_estado,
        ]
    );

    recalcular_avance_proyecto($infoAct['id_proyecto']);

    // Al forzar, actualizar_columna_proyecto_por_jerarquia limpiará la fijación manual
    $jerarquia = actualizar_columna_proyecto_por_jerarquia($infoAct['id_proyecto'], $forzar_guardado);

    $proyecto_finalizado = false;
    if (
        $nuevo_estado === 'completada'
        && ($jerarquia['columna_aplicada'] ?? null) === 'finalizado'
    ) {
        $proyecto_finalizado = true;
        try {
            $id_admin = (int)$infoAct['creado_por'];
            if ($id_admin && $id_admin != $user['id_usuario']) {
                db()->prepare("
                    INSERT INTO gestion_notificaciones (id_usuario, id_proyecto, id_actividad, tipo, titulo, mensaje)
                    VALUES (?, ?, ?, 'proyecto_finalizado', 'Proyecto finalizado', ?)
                ")->execute([
                    $id_admin,
                    (int)$infoAct['id_proyecto'],
                    (int)$id_actividad,
                    'Todas las actividades del proyecto "' . $infoAct['proyecto_nombre'] . '" están completadas. El proyecto se movió automáticamente a Finalizado.'
                ]);
            }
        } catch (Throwable $e) {
            error_log('Error al notificar proyecto finalizado: ' . $e->getMessage());
        }
    }

    json_response([
        'ok'                    => true,
        'estado'                => $nuevo_estado,
        'proyecto_finalizado'   => $proyecto_finalizado,
        'requiere_confirmacion' => $jerarquia['requiere_confirmacion'] ?? false,
        'columna_actual'        => $jerarquia['columna_actual'] ?? null,
        'columna_nueva'         => $jerarquia['columna_nueva'] ?? null,
        'fijada_por_nombre'     => $jerarquia['fijada_por_nombre'] ?? '',
        'columna_aplicada'      => $jerarquia['columna_aplicada'] ?? null,
        'nombre_proyecto'       => $infoAct['proyecto_nombre'] ?? null,
    ]);

} catch (Exception $e) {
    json_response(['error' => 'Error: ' . $e->getMessage()], 500);
}