<?php
// scripts/cron_recordatorios.php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/helpers.php';

// Evitar que se ejecute desde el navegador por seguridad (solo por consola o con llave secreta)
if (php_sapi_name() !== 'cli' && !isset($_GET['key'])) {
    die("Este script solo se puede ejecutar por consola o con la clave de seguridad.");
}

// Buscar actividades que vencen HOY o MAÑANA y que no estén completadas
$stmt = db()->prepare("
    SELECT a.id_actividad, a.titulo, a.id_proyecto, p.nombre AS proyecto_nombre,
           (SELECT id_usuario FROM gestion_actividades_responsables WHERE id_actividad = a.id_actividad LIMIT 1) as id_responsable
    FROM gestion_actividades a
    JOIN gestion_proyectos p ON p.id_proyecto = a.id_proyecto
    WHERE a.estado != 'completada' 
      AND a.archivada = FALSE AND a.eliminada = FALSE
      AND a.fecha_limite BETWEEN CURRENT_DATE AND CURRENT_DATE + INTERVAL '30 days'
");
$stmt->execute();
$actividades = $stmt->fetchAll();

$enviados = 0;

foreach ($actividades as $act) {
    if ($act['id_responsable']) {
        db()->prepare("
            INSERT INTO gestion_notificaciones (id_usuario, id_proyecto, id_actividad, tipo, titulo, mensaje)
            VALUES (?, ?, ?, 'recordatorio', 'Recordatorio de entrega', ?)
        ")->execute([
            $act['id_responsable'],
            $act['id_proyecto'],
            $act['id_actividad'],
            '¡Ojo! La actividad "' . $act['titulo'] . '" del proyecto "' . $act['proyecto_nombre'] . '" vence pronto. ¡No la dejes pasar!'
        ]);
        $enviados++;
    }
}

echo "✅ Se han enviado " . $enviados . " recordatorios de entrega.\n";