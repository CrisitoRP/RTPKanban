<?php
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';
require_login();

$user = current_user();
if (!$user) json_response(['error' => 'No autenticado'], 401);

$d = json_input();
$id_proyecto = $d['id_proyecto'] ?? 0;

if (!$id_proyecto) {
    json_response(['error' => 'ID de proyecto requerido'], 400);
}

if (!can_access_project($user, $id_proyecto)) {
    json_response(['error' => 'Sin permisos'], 403);
}

try {
    $resultado = actualizar_columna_proyecto_por_jerarquia((int)$id_proyecto, true);

    if (!empty($resultado['columna_aplicada'])) {
        $columna_label = [
            'sin_iniciar' => 'Sin iniciar',
            'en_curso'    => 'En curso',
            'en_revision' => 'En revisión',
            'finalizado'  => 'Finalizado',
            'programado'  => 'Programado',
            'bloqueado'   => 'Bloqueado',
        ][$resultado['columna_aplicada']] ?? $resultado['columna_aplicada'];

        registrar_historial(
            (int)$id_proyecto,
            'edicion',
            'columna_actualizada_por_jerarquia',
            'El usuario ' . $user['nombre_completo'] . ' confirmó aplicar la jerarquía. Proyecto movido a "' . $columna_label . '"',
            ['columna_aplicada' => $resultado['columna_aplicada']]
        );
    }

    json_response([
        'ok'                    => true,
        'requiere_confirmacion' => false,
        'columna_aplicada'      => $resultado['columna_aplicada'] ?? null,
        'nombre_proyecto'       => $resultado['nombre_proyecto'] ?? null,
    ]);

} catch (Exception $e) {
    json_response(['error' => 'Error: ' . $e->getMessage()], 500);
}