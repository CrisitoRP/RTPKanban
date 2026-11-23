<?php
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';

$user = current_user();
if (!$user) json_response(['error' => 'No autenticado'], 401);

// ============================================================
// FILTRO TRIMESTRE + AÑO + MODO PROYECTO
// ============================================================
$anioActual = (int) date('Y');
$mesActual  = (int) date('n');
$trimActual = (int) ceil($mesActual / 3);

$anio      = isset($_GET['anio'])      ? (int) $_GET['anio']      : $anioActual;
$trimestre = isset($_GET['trimestre']) ? (int) $_GET['trimestre'] : $trimActual;
$proyectoId = isset($_GET['proyecto']) && $_GET['proyecto'] !== '' ? (int) $_GET['proyecto'] : null;

if ($trimestre < 1 || $trimestre > 4) $trimestre = $trimActual;
if ($anio < 2000 || $anio > 2100)      $anio = $anioActual;

$mesInicio = ($trimestre - 1) * 3 + 1;
$mesFin    = $trimestre * 3;
$inicioTrim = sprintf('%04d-%02d-01 00:00:00', $anio, $mesInicio);
$finTrim    = date('Y-m-t 23:59:59', strtotime(sprintf('%04d-%02d-01', $anio, $mesFin)));

$etiquetasTrim = [1 => 'T1 · Ene–Mar', 2 => 'T2 · Abr–Jun', 3 => 'T3 · Jul–Sep', 4 => 'T4 · Oct–Dic'];
$etiquetaTrim = $etiquetasTrim[$trimestre] . ' ' . $anio;

// ============================================================
// PROYECTOS (filtrados por trimestre y opcionalmente por proyecto)
// ============================================================
if ($user['rol'] === 'administrador') {
    $stmt = db()->prepare("
        SELECT * FROM gestion_proyectos
        WHERE archivado = FALSE AND eliminado = FALSE
          AND creado_en >= ? AND creado_en <= ?
        ORDER BY creado_en DESC
    ");
    $stmt->execute([$inicioTrim, $finTrim]);
    $proyectos = $stmt->fetchAll();
} else {
    $stmt = db()->prepare("
        SELECT p.* FROM gestion_proyectos p
        JOIN gestion_miembros_proyecto m ON m.id_proyecto = p.id_proyecto
        WHERE m.id_usuario = ? AND p.archivado = FALSE AND p.eliminado = FALSE
          AND p.creado_en >= ? AND p.creado_en <= ?
        ORDER BY p.creado_en DESC
    ");
    $stmt->execute([$user['id_usuario'], $inicioTrim, $finTrim]);
    $proyectos = $stmt->fetchAll();
}

if ($proyectoId) {
    $proyectos = array_values(array_filter($proyectos, fn($p) => (int)$p['id_proyecto'] === $proyectoId));
}

$ids = array_column($proyectos, 'id_proyecto');

// Convertimos los IDs a un string "1,2,3" para inyectarlos directo al SQL.
$idsStr = $ids ? implode(',', array_map('intval', $ids)) : '0';

// ============================================================
// 1. SEMÁFORO POR PROYECTO
// ============================================================
$semaforo = [];
if ($ids) {
    $stmt = db()->prepare("
        SELECT
            p.id_proyecto,
            p.nombre AS proyecto,
            COUNT(a.id_actividad) FILTER (WHERE a.estado = 'completada') AS completadas,
            COUNT(a.id_actividad) FILTER (WHERE a.estado = 'en_curso') AS en_curso,
            COUNT(a.id_actividad) FILTER (WHERE a.estado = 'en_revision') AS en_revision,
            COUNT(a.id_actividad) FILTER (WHERE a.estado = 'por_hacer') AS por_hacer,
            COUNT(a.id_actividad) FILTER (WHERE a.estado = 'bloqueado') AS bloqueadas,
            COUNT(a.id_actividad) AS total
        FROM gestion_proyectos p
        LEFT JOIN gestion_actividades a ON a.id_proyecto = p.id_proyecto
            AND a.archivada = FALSE AND a.eliminada = FALSE
            AND a.actualizado_en >= ? AND a.actualizado_en <= ?
        WHERE p.id_proyecto IN ($idsStr)
        GROUP BY p.id_proyecto, p.nombre
        ORDER BY p.nombre
    ");
    $stmt->execute([$inicioTrim, $finTrim]);
    $semaforo = $stmt->fetchAll();
}

// ============================================================
// 2. CARGA POR RESPONSABLE (Incluyendo completadas)
// ============================================================
$carga = [];
if ($ids) {
    $stmt = db()->prepare("
        SELECT
            u.id_usuario,
            u.nombre_completo,
            COUNT(a.id_actividad) FILTER (WHERE a.fecha_limite > CURRENT_DATE + INTERVAL '7 days' OR a.estado = 'completada') AS verdes,
            COUNT(a.id_actividad) FILTER (WHERE a.fecha_limite BETWEEN CURRENT_DATE AND CURRENT_DATE + INTERVAL '7 days' AND a.estado <> 'completada') AS naranjas,
            COUNT(a.id_actividad) FILTER (WHERE a.fecha_limite < CURRENT_DATE AND a.estado <> 'completada') AS rojos,
            COUNT(a.id_actividad) AS total
        FROM gestion_usuarios u
        JOIN gestion_actividades a ON a.asignado_a = u.id_usuario
            AND a.id_proyecto IN ($idsStr)
            AND a.archivada = FALSE AND a.eliminada = FALSE
            AND a.actualizado_en >= ? AND a.actualizado_en <= ?
        WHERE u.activo = TRUE
          AND u.rol IN ('responsable','administrador')
        GROUP BY u.id_usuario, u.nombre_completo
        HAVING COUNT(a.id_actividad) > 0
        ORDER BY total DESC
    ");
    $stmt->execute([$inicioTrim, $finTrim]);
    $carga = $stmt->fetchAll();
}

// ============================================================
// 3. AVANCE CONTRA TIEMPO
// ============================================================
$avance_tiempo = [];
foreach ($proyectos as $p) {
    $hoy = new DateTime();
    $inicio = $p['fecha_inicio'] ? new DateTime($p['fecha_inicio']) : null;
    $fin = $p['fecha_fin'] ? new DateTime($p['fecha_fin']) : null;

    $tiempo_pct = 0;
    if ($inicio && $fin && $fin > $inicio) {
        $total = $inicio->diff($fin)->days;
        $transcurrido = $inicio->diff($hoy)->days;
        $tiempo_pct = $total > 0 ? min(100, round(($transcurrido / $total) * 100, 1)) : 0;
    }

    $avance_tiempo[] = [
        'proyecto'      => $p['nombre'],
        'id_proyecto'   => $p['id_proyecto'],
        'avance_real'   => (float) $p['porcentaje_avance'],
        'avance_tiempo' => $tiempo_pct,
    ];
}

// ============================================================
// 4. ÚLTIMO ACCESO DE RESPONSABLES
// ============================================================
$ultimo_acceso = [];
if ($ids) {
    $stmt = db()->prepare("
        SELECT DISTINCT
            u.id_usuario,
            u.nombre_completo,
            u.ultimo_acceso,
            u.umbral_alerta_dias,
            EXTRACT(DAY FROM (CURRENT_TIMESTAMP - u.ultimo_acceso))::INTEGER AS dias_sin_acceso
        FROM gestion_usuarios u
        JOIN gestion_actividades a ON a.asignado_a = u.id_usuario
            AND a.id_proyecto IN ($idsStr)
            AND a.archivada = FALSE AND a.eliminada = FALSE
            AND a.actualizado_en >= ? AND a.actualizado_en <= ?
        WHERE u.activo = TRUE
          AND u.rol IN ('responsable','administrador')
        ORDER BY u.ultimo_acceso ASC NULLS LAST
    ");
    $stmt->execute([$inicioTrim, $finTrim]);
    $ultimo_acceso = $stmt->fetchAll();
}

// ============================================================
// 5. PROYECTOS DETENIDOS (todos, sin Top 5, sin LIMIT)
// ============================================================
$detenidos = [];
if ($ids && !$proyectoId) {
    $stmt = db()->prepare("
        SELECT
            p.id_proyecto,
            p.nombre AS proyecto,
            p.id_responsable,
            u.nombre_completo AS responsable,
            COALESCE(p.ultima_actividad_en, p.actualizado_en, p.creado_en) AS ultima_actividad_en,
            GREATEST(0, EXTRACT(DAY FROM (CURRENT_TIMESTAMP - COALESCE(p.ultima_actividad_en, p.actualizado_en, p.creado_en)))::INTEGER) AS dias_sin_cambios
        FROM gestion_proyectos p
        LEFT JOIN gestion_usuarios u ON u.id_usuario = p.id_responsable
        WHERE p.id_proyecto IN ($idsStr)
          AND p.archivado = FALSE
          AND p.eliminado = FALSE
          AND p.estado NOT IN ('finalizado','cancelado')
          AND (p.columna_manual IS NULL OR p.columna_manual <> 'finalizado')
          AND (p.porcentaje_avance IS NULL OR p.porcentaje_avance < 100)
          AND COALESCE(p.ultima_actividad_en, p.actualizado_en, p.creado_en) < CURRENT_TIMESTAMP - INTERVAL '7 days'
        ORDER BY dias_sin_cambios DESC
    ");
    $stmt->execute();
    $detenidos = $stmt->fetchAll();
}

json_response([
    'meta' => [
        'anio' => $anio,
        'trimestre' => $trimestre,
        'etiqueta' => $etiquetaTrim,
        'proyecto' => $proyectoId,
        'modo' => $proyectoId ? 'proyecto' : 'general',
    ],
    'semaforo'       => $semaforo,
    'carga'          => $carga,
    'avance_tiempo'  => $avance_tiempo,
    'ultimo_acceso'  => $ultimo_acceso,
    'detenidos'      => $detenidos,
]);