<?php
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';
require_login();

$user = current_user();
if (!$user) json_response(['error' => 'No autenticado'], 401);

$d = json_input();
$id_actividad = $d['id_actividad'] ?? 0;
$campo        = $d['campo'] ?? '';
$fecha        = $d['fecha'] ?? null;

if (!$id_actividad || !in_array($campo, ['fecha_inicio', 'fecha_limite'], true)) {
    json_response(['error' => 'Parámetros inválidos'], 400);
}

if ($user['rol'] === 'visualizador') {
    json_response(['error' => 'Sin permisos'], 403);
}

$stmt = db()->prepare("
    SELECT a.id_proyecto, a.titulo, a.fecha_inicio, a.fecha_limite, a.estado,
           p.bloqueado, p.columna_manual
    FROM gestion_actividades a
    JOIN gestion_proyectos p ON p.id_proyecto = a.id_proyecto
    WHERE a.id_actividad = ? AND a.eliminada = FALSE
");
$stmt->execute([$id_actividad]);
$act = $stmt->fetch();

if (!$act) json_response(['error' => 'Actividad no encontrada'], 404);
if (!can_access_project($user, $act['id_proyecto'])) json_response(['error' => 'Sin acceso'], 403);
if (!empty($act['bloqueado'])) json_response(['error' => 'El proyecto está bloqueado'], 403);

// Validar coherencia de fechas
$fecha_inicio = ($campo === 'fecha_inicio') ? $fecha : $act['fecha_inicio'];
$fecha_limite = ($campo === 'fecha_limite') ? $fecha : $act['fecha_limite'];

if ($fecha_inicio && $fecha_limite) {
    // Convertimos a timestamp para comparar correctamente incluso si tienen horas distintas
    $ts_inicio = strtotime($fecha_inicio);
    $ts_limite = strtotime($fecha_limite);
    if ($ts_inicio > $ts_limite) {
        json_response(['error' => 'La fecha de inicio no puede ser posterior a la fecha límite'], 400);
    }
}

// Actualizar
$stmt = db()->prepare("UPDATE gestion_actividades SET $campo = ?, actualizado_en = NOW() WHERE id_actividad = ?");
$stmt->execute([$fecha ?: null, $id_actividad]);

registrar_historial(
    $act['id_proyecto'],
    'edicion',
    'fecha_actividad_actualizada',
    'Se actualizó la ' . ($campo === 'fecha_inicio' ? 'fecha de inicio' : 'fecha límite') . ' de la actividad "' . $act['titulo'] . '"',
    ['campo' => $campo, 'nueva_fecha' => $fecha]
);

// ✅ Recalcular jerarquía
$jerarquia = actualizar_columna_proyecto_por_jerarquia($act['id_proyecto']);

json_response([
    'ok'                    => true,
    'requiere_confirmacion' => $jerarquia['requiere_confirmacion'] ?? false,
    'columna_actual'        => $jerarquia['columna_actual'] ?? null,
    'columna_nueva'         => $jerarquia['columna_nueva'] ?? null,
    'fijada_por_nombre'     => $jerarquia['fijada_por_nombre'] ?? '',
    'columna_aplicada'      => $jerarquia['columna_aplicada'] ?? null,
]);