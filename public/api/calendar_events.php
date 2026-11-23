<?php
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';
require_login();

header('Content-Type: application/json; charset=utf-8');

$user = current_user();
$eventos = [];

try {
    // ============================================================
    // 1. PROYECTOS
    // ============================================================
    $sqlProyectos = "
        SELECT id_proyecto, nombre, fecha_inicio, fecha_fin, fecha_apertura, bloqueado_en, columna_manual
        FROM gestion_proyectos
        WHERE eliminado = FALSE AND archivado = FALSE
    ";
    
    if ($user['rol'] !== 'administrador') {
        $sqlProyectos = "
            SELECT p.id_proyecto, p.nombre, p.fecha_inicio, p.fecha_fin, p.fecha_apertura, p.bloqueado_en, p.columna_manual
            FROM gestion_proyectos p
            JOIN gestion_miembros_proyecto m ON m.id_proyecto = p.id_proyecto
            WHERE p.eliminado = FALSE AND p.archivado = FALSE AND m.id_usuario = ?
        ";
        $stmtProy = db()->prepare($sqlProyectos);
        $stmtProy->execute([$user['id_usuario']]);
    } else {
        $stmtProy = db()->query($sqlProyectos);
    }

    $proyectos = $stmtProy->fetchAll();

    foreach ($proyectos as $p) {
        // Inicio de proyecto (Azul)
        if (!empty($p['fecha_inicio'])) {
            $start = $p['fecha_inicio'] . 'T00:00:00';
            $end = date('Y-m-d\TH:i:s', strtotime($start . ' +1 hour'));
            $eventos[] = [
                'title' => '▶ Inicio: ' . $p['nombre'],
                'start' => $start,
                'end' => $end,
                'backgroundColor' => '#eff6ff',
                'borderColor' => '#266cb4',
                'textColor' => '#1e3a8a',
                'url' => 'project_detail.php?id=' . $p['id_proyecto'],
                'extendedProps' => ['descripcion' => 'Inicio del proyecto']
            ];
        }

        // Entrega de proyecto (Verde)
        if (!empty($p['fecha_fin'])) {
            $start = $p['fecha_fin'] . 'T00:00:00';
            $end = date('Y-m-d\TH:i:s', strtotime($start . ' +1 hour'));
            $eventos[] = [
                'title' => '🏁 Entrega: ' . $p['nombre'],
                'start' => $start,
                'end' => $end,
                'backgroundColor' => '#f4ffdf',
                'borderColor' => '#78BE20',
                'textColor' => '#3f6212',
                'url' => 'project_detail.php?id=' . $p['id_proyecto'],
                'extendedProps' => ['descripcion' => 'Fecha límite de entrega del proyecto']
            ];
        }

        // Programado (Naranja)
        if (!empty($p['fecha_apertura'])) {
            $start = date('Y-m-d\TH:i:s', strtotime($p['fecha_apertura']));
            $end = date('Y-m-d\TH:i:s', strtotime($start . ' +1 hour'));
            $eventos[] = [
                'title' => '⏳ Programado: ' . $p['nombre'],
                'start' => $start,
                'end' => $end,
                'backgroundColor' => '#fff7ed',
                'borderColor' => '#F08217',
                'textColor' => '#9a3412',
                'url' => 'project_detail.php?id=' . $p['id_proyecto'],
                'extendedProps' => ['descripcion' => 'Apertura programada del proyecto']
            ];
        }

        // Bloqueado (Rojo)
        if (!empty($p['bloqueado_en'])) {
            $start = date('Y-m-d\TH:i:s', strtotime($p['bloqueado_en']));
            $end = date('Y-m-d\TH:i:s', strtotime($start . ' +1 hour'));
            $eventos[] = [
                'title' => '🔒 Bloqueado: ' . $p['nombre'],
                'start' => $start,
                'end' => $end,
                'backgroundColor' => '#fef2f2',
                'borderColor' => '#E5074C',
                'textColor' => '#991b1b',
                'url' => 'project_detail.php?id=' . $p['id_proyecto'],
                'extendedProps' => ['descripcion' => 'El proyecto fue bloqueado en esta fecha']
            ];
        }
    }

    // ============================================================
    // 2. ACTIVIDADES
    // ============================================================
    $sqlActividades = "
        SELECT a.id_actividad, a.titulo, a.fecha_inicio, a.fecha_limite, a.id_proyecto
        FROM gestion_actividades a
        JOIN gestion_proyectos p ON p.id_proyecto = a.id_proyecto
        WHERE a.eliminada = FALSE AND a.archivada = FALSE AND p.eliminado = FALSE AND p.archivado = FALSE
    ";

    if ($user['rol'] !== 'administrador') {
        $sqlActividades = "
            SELECT a.id_actividad, a.titulo, a.fecha_inicio, a.fecha_limite, a.id_proyecto
            FROM gestion_actividades a
            JOIN gestion_proyectos p ON p.id_proyecto = a.id_proyecto
            JOIN gestion_miembros_proyecto m ON m.id_proyecto = p.id_proyecto
            WHERE a.eliminada = FALSE AND a.archivada = FALSE AND p.eliminado = FALSE AND p.archivado = FALSE AND m.id_usuario = ?
        ";
        $stmtAct = db()->prepare($sqlActividades);
        $stmtAct->execute([$user['id_usuario']]);
    } else {
        $stmtAct = db()->query($sqlActividades);
    }

    $actividades = $stmtAct->fetchAll();

    foreach ($actividades as $a) {
        $urlActividad = 'project_detail.php?id=' . $a['id_proyecto'];

        // Inicio de actividad (Azul)
        if (!empty($a['fecha_inicio'])) {
            $start = $a['fecha_inicio'] . 'T00:00:00';
            $end = date('Y-m-d\TH:i:s', strtotime($start . ' +1 hour'));
            $eventos[] = [
                'title' => '🔄 Inicio act: ' . $a['titulo'],
                'start' => $start,
                'end' => $end,
                'backgroundColor' => '#eff6ff',
                'borderColor' => '#266cb4',
                'textColor' => '#1e3a8a',
                'url' => $urlActividad,
                'extendedProps' => ['descripcion' => 'Inicio de la actividad']
            ];
        }

        // Límite de actividad (Verde)
        if (!empty($a['fecha_limite'])) {
            $start = $a['fecha_limite'] . 'T00:00:00';
            $end = date('Y-m-d\TH:i:s', strtotime($start . ' +1 hour'));
            $eventos[] = [
                'title' => '⚠ Límite act: ' . $a['titulo'],
                'start' => $start,
                'end' => $end,
                'backgroundColor' => '#f4ffdf',
                'borderColor' => '#78BE20',
                'textColor' => '#3f6212',
                'url' => $urlActividad,
                'extendedProps' => ['descripcion' => 'Fecha límite de la actividad']
            ];
        }
    }

    echo json_encode($eventos);

} catch (Throwable $e) {
    error_log('Error en calendar_events: ' . $e->getMessage());
    echo json_encode([]);
}