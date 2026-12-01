<?php
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';

$user = current_user();
if (!$user) json_response(['error' => 'No autenticado'], 401);

if ($user['rol'] === 'visualizador') {
    json_response(['error' => 'Sin permisos para cambiar la prioridad'], 403);
}

$d = json_input();
$id_actividad    = $d['id_actividad'] ?? 0;
$nueva_prioridad = $d['prioridad'] ?? '';
$forzar_guardado = !empty($d['forzar_guardado']);   // <- NUEVO

if (!$id_actividad || !$nueva_prioridad) {
    json_response(['error' => 'Datos incompletos'], 400);
}

if (!in_array($nueva_prioridad, ['baja', 'media', 'alta', 'critica'])) {
    json_response(['error' => 'Prioridad no válida'], 400);
}

$stmt = db()->prepare("
    SELECT a.id_proyecto, a.titulo, a.prioridad, a.estado,
           p.nombre AS proyecto_nombre, p.columna_manual, p.columna_fijada_manualmente
    FROM gestion_actividades a
    JOIN gestion_proyectos p ON p.id_proyecto = a.id_proyecto
    WHERE a.id_actividad = ?
");
$stmt->execute([$id_actividad]);
$act = $stmt->fetch();

if (!$act) json_response(['error' => 'Actividad no encontrada'], 404);
if (!can_access_project($user, $act['id_proyecto'])) {
    json_response(['error' => 'Sin permisos'], 403);
}
if ($act['estado'] === 'bloqueado') {
    json_response(['error' => 'La actividad está bloqueada'], 403);
}

bloquear_si_proyecto_bloqueado($act['id_proyecto']);

$prioridad_anterior = $act['prioridad'] ?? 'media';

// ============================================================
// Simulación de jerarquía (solo si NO se está forzando)
// ============================================================
if (!$forzar_guardado) {
    $stmtConteo = db()->prepare("
        SELECT estado, COUNT(*) AS cnt
        FROM gestion_actividades
        WHERE id_proyecto = ? AND archivada = FALSE AND eliminada = FALSE
        GROUP BY estado
    ");
    $stmtConteo->execute([$act['id_proyecto']]);
    $conteo = [];
    foreach ($stmtConteo->fetchAll() as $r) {
        $conteo[$r['estado']] = (int)$r['cnt'];
    }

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

    if (
        !empty($act['columna_fijada_manualmente'])
        && $nuevo_estado_jerarquia !== null
        && $act['columna_manual'] !== $nuevo_estado_jerarquia
    ) {
        $nombre = '';
        $stmtFij = db()->prepare("
            SELECT u.nombre_completo
            FROM gestion_proyectos p
            LEFT JOIN gestion_usuarios u ON u.id_usuario = p.fijada_por_usuario_id
            WHERE p.id_proyecto = ?
        ");
        $stmtFij->execute([$act['id_proyecto']]);
        $rowFij = $stmtFij->fetch();
        $nombre = $rowFij['nombre_completo'] ?? '';

        json_response([
            'ok'                    => true,
            'requiere_confirmacion' => true,
            'modal'                 => 'B',   // <- opcional
            'columna_actual'        => $act['columna_manual'],
            'columna_nueva'         => $nuevo_estado_jerarquia,
            'fijada_por_nombre'     => $nombre,
            'id_proyecto'           => (int)$act['id_proyecto'],
            'nombre_proyecto'       => $act['proyecto_nombre'] ?? null,
        ]);
        return;
    }
}

// ============================================================
// Aplicar cambio de prioridad
// ============================================================
db()->prepare("
    UPDATE gestion_actividades
    SET prioridad = ?, actualizado_en = NOW()
    WHERE id_actividad = ?
")->execute([$nueva_prioridad, $id_actividad]);

registrar_historial(
    $act['id_proyecto'],
    'edicion',
    'actividad_prioridad_cambiada',
    'Se cambió la prioridad de la actividad "' . $act['titulo'] . '" de ' . priority_label($prioridad_anterior) . ' a ' . priority_label($nueva_prioridad),
    [
        'id_actividad' => $id_actividad,
        'anterior'     => $prioridad_anterior,
        'nueva'        => $nueva_prioridad
    ]
);

// ✅ CLAVE: pasar $forzar_guardado
$jerarquia = actualizar_columna_proyecto_por_jerarquia($act['id_proyecto'], $forzar_guardado);

json_response([
    'ok'                    => true,
    'prioridad'             => $nueva_prioridad,
    'nombre_proyecto'       => $act['proyecto_nombre'] ?? null,
    'requiere_confirmacion' => $jerarquia['requiere_confirmacion'] ?? false,
    'columna_actual'        => $jerarquia['columna_actual'] ?? null,
    'columna_nueva'         => $jerarquia['columna_nueva'] ?? null,
    'fijada_por_nombre'     => $jerarquia['fijada_por_nombre'] ?? '',
    'columna_aplicada'      => $jerarquia['columna_aplicada'] ?? null,
]);