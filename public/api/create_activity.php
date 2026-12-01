<?php
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';

$user = current_user();
if (!$user) json_response(['error' => 'No autenticado'], 401);
if ($user['rol'] === 'visualizador') json_response(['error' => 'Sin permisos'], 403);

$d = json_input();
$id_proyecto = $d['id_proyecto'] ?? 0;
$titulo = trim($d['titulo'] ?? '');
$descripcion = trim($d['descripcion'] ?? '');
$fecha = $d['fecha'] ?? null;
$prioridad = $d['prioridad'] ?? 'media';
$asignado = $d['asignado_a'] ?? null;

$fecha_inicio       = !empty($d['fecha_inicio']) ? $d['fecha_inicio'] : null;
$porcentaje_aporte  = isset($d['porcentaje_aporte']) ? (float)$d['porcentaje_aporte'] : 0;
$estado             = $d['estado'] ?? 'por_hacer';

if (!$id_proyecto || !$titulo) {
    json_response(['error' => 'Faltan datos obligatorios'], 400);
}

if (!in_array($prioridad, ['baja','media','alta','critica'])) {
    $prioridad = 'media';
}

if (!in_array($estado, ['por_hacer','en_curso','en_revision','programado','completada','bloqueado'])) {
    $estado = 'por_hacer';
}

if ($porcentaje_aporte < 0)   $porcentaje_aporte = 0;
if ($porcentaje_aporte > 100) $porcentaje_aporte = 100;

bloquear_si_proyecto_bloqueado($id_proyecto);

// Nombre del proyecto para el toast
$stmtProy = db()->prepare("SELECT nombre FROM gestion_proyectos WHERE id_proyecto = ?");
$stmtProy->execute([$id_proyecto]);
$proyecto_nombre = $stmtProy->fetchColumn() ?: null;

try {
    $stmt = db()->prepare("
        INSERT INTO gestion_actividades
            (id_proyecto, titulo, descripcion, estado, prioridad, fecha_inicio, fecha_limite, asignado_a, porcentaje_aporte, creado_por)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        RETURNING id_actividad
    ");
    $stmt->execute([
        $id_proyecto,
        $titulo,
        $descripcion ?: null,
        $estado,
        $prioridad,
        $fecha_inicio ?: null,
        $fecha ?: null,
        $asignado ?: null,
        $porcentaje_aporte,
        $user['id_usuario']
    ]);

    $row = $stmt->fetch();
    $id_actividad = $row['id_actividad'] ?? null;

    registrar_historial(
        $id_proyecto,
        'creacion',
        'actividad_creada',
        'Se creó la actividad "' . $titulo . '"',
        [
            'id_actividad'      => $id_actividad,
            'prioridad'         => $prioridad,
            'fecha_inicio'      => $fecha_inicio,
            'fecha_limite'      => $fecha,
            'estado'            => $estado,
            'porcentaje_aporte' => $porcentaje_aporte
        ]
    );

    if ($asignado && $asignado != $user['id_usuario']) {
        db()->prepare("
            INSERT INTO gestion_notificaciones (id_usuario, id_proyecto, id_actividad, tipo, titulo, mensaje)
            VALUES (?, ?, ?, 'asignacion', ?, ?)
        ")->execute([
            $asignado,
            $id_proyecto,
            $id_actividad,
            'Nueva actividad asignada',
            'Se te asignó la actividad "' . $titulo . '"'
        ]);
    }

    // ✅ 1. Recalcular % de avance del proyecto
    recalcular_avance_proyecto($id_proyecto);

    // ✅ 2. Mover el proyecto según jerarquía (capturando resultado)
    $jerarquia = actualizar_columna_proyecto_por_jerarquia($id_proyecto);

    json_response([
        'ok'                    => true,
        'id_actividad'          => $id_actividad,
        'nombre_proyecto'       => $proyecto_nombre,
        'requiere_confirmacion' => $jerarquia['requiere_confirmacion'] ?? false,
        'columna_actual'        => $jerarquia['columna_actual'] ?? null,
        'columna_nueva'         => $jerarquia['columna_nueva'] ?? null,
        'fijada_por_nombre'     => $jerarquia['fijada_por_nombre'] ?? '',
        'columna_aplicada'      => $jerarquia['columna_aplicada'] ?? null,
    ]);

} catch (Exception $e) {
    json_response(['error' => 'Error: ' . $e->getMessage()], 500);
}