<?php
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';

$user = current_user();
if (!$user || $user['rol'] !== 'administrador') {
    json_response(['error' => 'Solo el administrador puede aperturar proyectos'], 403);
}

$d = json_input();
$id_proyecto = $d['id_proyecto'] ?? 0;

if (!$id_proyecto) json_response(['error' => 'Falta id_proyecto'], 400);

try {
    // 1. Actualizar el proyecto: quitar programación, poner abierto, quitar bloqueo
    db()->prepare("
        UPDATE gestion_proyectos
        SET fecha_apertura = NULL,
            abierto = TRUE,
            bloqueado = FALSE,
            bloqueado_en = NULL,
            motivo_bloqueo = NULL,
            columna_fijada_manualmente = FALSE,
            actualizado_en = NOW()
        WHERE id_proyecto = ?
    ")->execute([$id_proyecto]);

    // 2. Forzar el recálculo de la jerarquía (para que se mueva a la columna de sus actividades)
    $resultado = actualizar_columna_proyecto_por_jerarquia((int)$id_proyecto, true);

    // 3. Obtener el nombre del proyecto para el Toast
    $stmtNom = db()->prepare("SELECT nombre FROM gestion_proyectos WHERE id_proyecto = ?");
    $stmtNom->execute([$id_proyecto]);
    $proyecto_nombre = $stmtNom->fetchColumn() ?: null;

    // 4. Registrar en el historial
    registrar_historial(
        (int)$id_proyecto,
        'edicion',
        'proyecto_aperturado',
        'El administrador aperturó el proyecto manualmente',
        ['accion' => 'aperturar_ahora']
    );

    json_response([
        'ok'               => true,
        'columna_aplicada' => $resultado['columna_aplicada'] ?? 'en_revision',
        'nombre_proyecto'  => $proyecto_nombre,
    ]);

} catch (Exception $e) {
    json_response(['error' => 'Error: ' . $e->getMessage()], 500);
}