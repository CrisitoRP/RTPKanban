<?php
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';

$user = current_user();
if (!$user || $user['rol'] === 'visualizador') {
    json_response(['error' => 'Sin permisos'], 403);
}

$d = json_input();
$id_actividad = $d['id_actividad'] ?? 0;
$accion = $d['accion'] ?? 'archivar';

if (!$id_actividad) json_response(['error' => 'ID requerido'], 400);

// 🔍 Obtener info de la actividad + nombre del proyecto
$a = db()->prepare("
    SELECT a.id_proyecto, a.titulo, a.estado, p.nombre AS proyecto_nombre
    FROM gestion_actividades a
    JOIN gestion_proyectos p ON p.id_proyecto = a.id_proyecto
    WHERE a.id_actividad = ?
");
$a->execute([$id_actividad]);
$act = $a->fetch();

if (!$act) json_response(['error' => 'Actividad no encontrada'], 404);
if ($accion === 'archivar' && $act['estado'] !== 'completada') {
    json_response(['error' => 'Solo se pueden archivar actividades completadas'], 400);
}

$id_proyecto      = (int)$act['id_proyecto'];
$titulo_actividad = $act['titulo'];
$proyecto_nombre  = $act['proyecto_nombre'] ?? null;

// 🔒 Verificar que el proyecto NO esté bloqueado
bloquear_si_proyecto_bloqueado($id_proyecto);

if ($accion === 'archivar') {
    db()->prepare("
        UPDATE gestion_actividades
        SET archivada = TRUE, archivada_en = NOW(), archivada_por = ?
        WHERE id_actividad = ?
    ")->execute([$user['id_usuario'], $id_actividad]);

    registrar_historial(
        $id_proyecto,
        'edicion',
        'actividad_archivada',
        'Se archivó la actividad "' . $titulo_actividad . '"',
        ['id_actividad' => $id_actividad]
    );

} else {
    db()->prepare("
        UPDATE gestion_actividades
        SET archivada = FALSE, archivada_en = NULL, archivada_por = NULL
        WHERE id_actividad = ?
    ")->execute([$id_actividad]);

    registrar_historial(
        $id_proyecto,
        'edicion',
        'actividad_desarchivada',
        'Se desarchivó la actividad "' . $titulo_actividad . '"',
        ['id_actividad' => $id_actividad]
    );
}

// ✅ 1. Recalcular % de avance del proyecto
recalcular_avance_proyecto($id_proyecto);

// ✅ 2. Mover el proyecto según jerarquía (capturando resultado)
$jerarquia = actualizar_columna_proyecto_por_jerarquia($id_proyecto);

json_response([
    'ok'                    => true,
    'nombre_proyecto'       => $proyecto_nombre,
    'requiere_confirmacion' => $jerarquia['requiere_confirmacion'] ?? false,
    'columna_actual'        => $jerarquia['columna_actual'] ?? null,
    'columna_nueva'         => $jerarquia['columna_nueva'] ?? null,
    'fijada_por_nombre'     => $jerarquia['fijada_por_nombre'] ?? '',
    'columna_aplicada'      => $jerarquia['columna_aplicada'] ?? null,
]);