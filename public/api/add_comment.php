<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/helpers.php';

$user = current_user();
if (!$user) json_response(['error' => 'No autenticado'], 401);

$id_actividad = (int)($_POST['id_actividad'] ?? 0);
$contenido = trim($_POST['contenido'] ?? '');

if (!$id_actividad || !$contenido) json_response(['error' => 'Datos incompletos'], 400);

$stmt = db()->prepare("
    SELECT a.id_proyecto, a.estado, a.titulo, p.nombre AS proyecto_nombre, p.creado_por 
    FROM gestion_actividades a
    JOIN gestion_proyectos p ON p.id_proyecto = a.id_proyecto
    WHERE a.id_actividad = ?
");
$stmt->execute([$id_actividad]);
$act = $stmt->fetch();

if (!$act) json_response(['error' => 'Actividad no encontrada'], 404);
if (!can_access_project($user, $act['id_proyecto'])) json_response(['error' => 'Sin permisos'], 403);

// 🔒 Verificar que el proyecto NO esté bloqueado
bloquear_si_proyecto_bloqueado($act['id_proyecto']);

$es_admin = ($user['rol'] === 'administrador' && $act['estado'] === 'bloqueado');

// Insertar el comentario
db()->prepare("
    INSERT INTO gestion_comentarios_actividad (id_actividad, id_usuario, contenido, es_nota_admin)
    VALUES (?, ?, ?, ?)
")->execute([$id_actividad, $user['id_usuario'], $contenido, $es_admin]);

// ✅ NUEVO: Notificar a los responsables y al creador del proyecto
try {
    // 1. Obtener a todos los responsables de esta actividad
    $stmtResp = db()->prepare("
        SELECT id_usuario 
        FROM gestion_actividades_responsables 
        WHERE id_actividad = ? AND id_usuario != ?
    ");
    $stmtResp->execute([$id_actividad, $user['id_usuario']]);
    $responsables = $stmtResp->fetchAll(PDO::FETCH_COLUMN);

    // 2. Agregar al creador del proyecto (si no es el mismo usuario y no está ya en la lista)
    if (!empty($act['creado_por']) && $act['creado_por'] != $user['id_usuario']) {
        if (!in_array((int)$act['creado_por'], array_map('intval', $responsables), true)) {
            $responsables[] = (int)$act['creado_por'];
        }
    }

    // 3. Enviar la notificación a cada uno
    if (!empty($responsables)) {
        $extracto = mb_strimwidth($contenido, 0, 50, '...'); // Corta a 50 caracteres
        $mensaje = $user['nombre_completo'] . ' comentó en la actividad "' . $act['titulo'] . '": "' . $extracto . '"';

        foreach ($responsables as $id_resp) {
            db()->prepare("
                INSERT INTO gestion_notificaciones (id_usuario, id_proyecto, id_actividad, tipo, titulo, mensaje)
                VALUES (?, ?, ?, 'comentario', 'Nuevo comentario', ?)
            ")->execute([
                (int)$id_resp,
                (int)$act['id_proyecto'],
                $id_actividad,
                $mensaje
            ]);
        }
    }
} catch (Throwable $e) {
    error_log('Error al notificar comentario: ' . $e->getMessage());
}

json_response(['ok' => true]);