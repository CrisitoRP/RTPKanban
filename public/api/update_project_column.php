<?php
require_once __DIR__ . '/../../src/auth.php';
require_once __DIR__ . '/../../src/helpers.php';
require_login();

$user = current_user();
if (!$user || $user['rol'] !== 'administrador') {
    json_response(['error' => 'Solo el administrador puede mover proyectos manualmente'], 403);
}

$d = json_input();
$id_proyecto = $d['id_proyecto'] ?? 0;
$columna     = $d['columna'] ?? null;
$orden       = (int)($d['orden'] ?? 0);
$confirmar   = !empty($d['confirmar']);
$fecha_apertura = $d['fecha_apertura'] ?? null;
$motivo      = $d['motivo'] ?? null;

if (!$id_proyecto || !$columna) {
    json_response(['error' => 'Datos incompletos'], 400);
}

$columnas_validas = ['sin_iniciar', 'en_curso', 'en_revision', 'finalizado', 'programado', 'bloqueado'];
if (!in_array($columna, $columnas_validas, true)) {
    json_response(['error' => 'Columna no válida'], 400);
}

$stmt = db()->prepare("SELECT id_proyecto, nombre FROM gestion_proyectos WHERE id_proyecto = ? AND eliminado = FALSE");
$stmt->execute([$id_proyecto]);
$proy = $stmt->fetch();
if (!$proy) {
    json_response(['error' => 'Proyecto no encontrado'], 404);
}

try {
    // 1. Calcular conteos de actividades (para Modal A)
    $stmtConteo = db()->prepare("
        SELECT estado, COUNT(*) AS cnt
        FROM gestion_actividades
        WHERE id_proyecto = ? AND archivada = FALSE AND eliminada = FALSE
        GROUP BY estado
    ");
    $stmtConteo->execute([(int)$id_proyecto]);
    $conteo = [];
    foreach ($stmtConteo->fetchAll() as $r) {
        $conteo[$r['estado']] = (int)$r['cnt'];
    }
    $total = array_sum($conteo);

    // 2. Calcular columna que dicta la JERARQUÍA
    $columna_jerarquia = null;
    if ($total > 0) {
        if (!empty($conteo['en_revision'])) {
            $columna_jerarquia = 'en_revision';
        } elseif (!empty($conteo['en_curso'])) {
            $columna_jerarquia = 'en_curso';
        } elseif (!empty($conteo['por_hacer'])) {
            $columna_jerarquia = 'sin_iniciar';
        } elseif (!empty($conteo['programado'])) {
            $columna_jerarquia = 'programado';
        } elseif (!empty($conteo['bloqueado'])) {
            $columna_jerarquia = 'bloqueado';
        } elseif (($conteo['completada'] ?? 0) === $total) {
            $columna_jerarquia = 'finalizado';
        }
    }

    $hay_discrepancia = ($columna_jerarquia !== null && $columna_jerarquia !== $columna);

    // 🔒 FIX: Ignorar el Modal A si es un bloqueo o programación (son acciones manuales intencionales)
    $es_accion_manual_forzada = in_array($columna, ['bloqueado', 'programado'], true);

    // 3. Si hay discrepancia y NO se ha confirmado (y no es bloqueo/programado) → devolver datos para Modal A
    if ($hay_discrepancia && !$confirmar && !$es_accion_manual_forzada) {
        json_response([
            'ok'                  => true,
            'requiere_confirmacion'=> true,
            'modal'               => 'A',
            'columna_actual'      => $columna,
            'columna_nueva'       => $columna_jerarquia,
            'id_proyecto'         => (int)$id_proyecto,
            'nombre_proyecto'     => $proy['nombre'],
            'resumen_actividades' => [
                'total'       => $total,
                'por_hacer'   => $conteo['por_hacer']   ?? 0,
                'en_curso'    => $conteo['en_curso']    ?? 0,
                'en_revision' => $conteo['en_revision'] ?? 0,
                'programado'  => $conteo['programado']  ?? 0,
                'bloqueado'   => $conteo['bloqueado']   ?? 0,
                'completada'  => $conteo['completada']  ?? 0,
            ],
        ]);
        return;
    }

    // 4. Aplicar: fijar columna manual
    fijar_columna_proyecto((int)$id_proyecto, $columna, $orden, (int)$user['id_usuario']);

    // 5. Si se está moviendo a programado o bloqueado, actualizar esas banderas
    $updates_extra = [];
    $params_extra = [];

    if ($columna === 'programado' && $fecha_apertura) {
        $updates_extra[] = "fecha_apertura = ?";
        $params_extra[] = $fecha_apertura;
    } elseif ($columna === 'bloqueado') {
        $updates_extra[] = "bloqueado = TRUE";
        $updates_extra[] = "bloqueado_en = NOW()";
        $updates_extra[] = "bloqueado_por = ?"; // 🔒 FIX: Guardar quién lo bloqueó
        $params_extra[] = (int)$user['id_usuario'];
        
        if ($motivo) {
            $updates_extra[] = "motivo_bloqueo = ?";
            $params_extra[] = $motivo;
        }
    } elseif (in_array($columna, ['sin_iniciar', 'en_curso', 'en_revision', 'finalizado'])) {
        // Si se mueve a un estado operativo, desbloquear/desprogramar
        $updates_extra[] = "bloqueado = FALSE";
        $updates_extra[] = "bloqueado_en = NULL";
        $updates_extra[] = "motivo_bloqueo = NULL";
        $updates_extra[] = "fecha_apertura = NULL";
    }

    if (!empty($updates_extra)) {
        $sql = "UPDATE gestion_proyectos SET " . implode(', ', $updates_extra) . " WHERE id_proyecto = ?";
        $params_extra[] = (int)$id_proyecto;
        db()->prepare($sql)->execute($params_extra);
    }

    $columna_label = [
        'sin_iniciar' => 'Sin iniciar',
        'en_curso'    => 'En curso',
        'en_revision' => 'En revisión',
        'finalizado'  => 'Finalizado',
        'programado'  => 'Programado',
        'bloqueado'   => 'Bloqueado',
    ][$columna] ?? $columna;

    registrar_historial(
        (int)$id_proyecto,
        'edicion',
        'proyecto_movido_manualmente',
        'El administrador movió manualmente el proyecto a la columna "' . $columna_label . '"',
        ['columna' => $columna, 'orden' => $orden]
    );

    json_response([
        'ok'              => true,
        'requiere_confirmacion' => false,
        'columna'         => $columna,
        'columna_actual'  => $columna,
        'columna_nueva'   => $columna,
        'fijado'          => true,
        'nombre_proyecto' => $proy['nombre'],
    ]);

} catch (Throwable $e) { // 🔒 FIX: Throwable en lugar de Exception
    json_response(['error' => 'Error: ' . $e->getMessage()], 500);
}