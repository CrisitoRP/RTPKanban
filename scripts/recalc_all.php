<?php
/**
 * ============================================================
 * SCRIPT TEMPORAL DE MIGRACIÓN — RECALCULAR ESTADOS
 * ============================================================
 *
 * Propósito:
 *   Recorre todos los proyectos activos y recalcula:
 *     - estado (activo / en_riesgo / finalizado / detenido)
 *     - porcentaje_avance (suma de aportes de actividades completadas)
 *
 * Úsalo UNA SOLA VEZ después de aplicar los cambios en
 * src/project_state.php para arreglar los proyectos que
 * quedaron con estado y % inconsistentes (ej. 26% con "sin iniciar").
 *
 * Uso:
 *   Desde la raíz del proyecto:
 *     php scripts/recalc_all.php
 *
 *   O con ruta explícita:
 *     php C:\Users\kcribera\Documents\GitHub\RTPKanban\scripts\recalc_all.php
 *
 * ⚠️ IMPORTANTE: BORRA este archivo después de correrlo.
 * ============================================================
 */

// Detectar si se ejecuta desde CLI o desde el navegador
$es_cli = (php_sapi_name() === 'cli');

if ($es_cli) {
    echo "\n";
    echo "============================================================\n";
    echo "  RECÁLCULO MASIVO DE ESTADOS DE PROYECTOS\n";
    echo "============================================================\n\n";
} else {
    header('Content-Type: text/plain; charset=utf-8');
    echo "RECÁLCULO MASIVO DE ESTADOS DE PROYECTOS\n";
    echo "========================================\n\n";
}

// Cargar dependencias (rutas relativas al script, no al CWD)
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/helpers.php';
require_once __DIR__ . '/../src/project_state.php';

// Verificar que la función exista (por si no se aplicó el paso anterior)
if (!function_exists('recalcular_estado_proyecto')) {
    $msg = "❌ ERROR: La función recalcular_estado_proyecto() no existe.\n"
         . "   Asegúrate de haber agregado la función al final de src/project_state.php\n";
    if ($es_cli) { fwrite(STDERR, $msg); exit(1); }
    echo $msg; exit;
}

// Traer todos los proyectos no eliminados
try {
    $ids = db()->query("
        SELECT id_proyecto
        FROM gestion_proyectos
        WHERE eliminado = FALSE
        ORDER BY id_proyecto ASC
    ")->fetchAll(PDO::FETCH_COLUMN);
} catch (Throwable $e) {
    $msg = "❌ ERROR al consultar proyectos: " . $e->getMessage() . "\n";
    if ($es_cli) { fwrite(STDERR, $msg); exit(1); }
    echo $msg; exit;
}

$total = count($ids);

if ($total === 0) {
    echo "No hay proyectos para recalcular.\n";
    exit(0);
}

echo "Proyectos encontrados: {$total}\n\n";
echo "Procesando...\n";
echo "------------------------------------------------------------\n";

$cambios    = 0;
$sin_cambio = 0;
$errores    = 0;

foreach ($ids as $id) {
    $id = (int)$id;

    try {
        // Leer estado ANTES para detectar si hubo cambio
        $stmt = db()->prepare("
            SELECT estado, porcentaje_avance, nombre
            FROM gestion_proyectos
            WHERE id_proyecto = ?
        ");
        $stmt->execute([$id]);
        $antes = $stmt->fetch();

        if (!$antes) {
            echo "  [{$id}] ⚠️  Proyecto no encontrado, se omite.\n";
            continue;
        }

        $estado_antes = $antes['estado'];
        $pct_antes    = (float)$antes['porcentaje_avance'];
        $nombre       = $antes['nombre'] ?? '(sin nombre)';

        // Ejecutar recálculo
        $resultado = recalcular_estado_proyecto($id, null);

        if ($resultado === null) {
            echo "  [{$id}] ⚠️  No se pudo recalcular (proyecto no encontrado).\n";
            $errores++;
            continue;
        }

        // Leer estado DESPUÉS para mostrar el cambio real
        $stmt = db()->prepare("
            SELECT estado, porcentaje_avance
            FROM gestion_proyectos
            WHERE id_proyecto = ?
        ");
        $stmt->execute([$id]);
        $despues = $stmt->fetch();

        $estado_despues = $despues['estado'];
        $pct_despues    = (float)$despues['porcentaje_avance'];

        $hubo_cambio_estado = ((string)$estado_antes !== (string)$estado_despues);
        $hubo_cambio_pct    = (abs($pct_antes - $pct_despues) > 0.005);

        $nombre_corto = mb_strlen($nombre) > 35
            ? mb_substr($nombre, 0, 32) . '...'
            : $nombre;

        if ($hubo_cambio_estado || $hubo_cambio_pct) {
            $cambios++;
            $detalle = [];
            if ($hubo_cambio_estado) {
                $detalle[] = "estado: {$estado_antes} → {$estado_despues}";
            }
            if ($hubo_cambio_pct) {
                $detalle[] = "avance: " . number_format($pct_antes, 2) . "% → " . number_format($pct_despues, 2) . "%";
            }
            echo "  [{$id}] ✅ {$nombre_corto}\n";
            echo "         " . implode(' · ', $detalle) . "\n";
        } else {
            $sin_cambio++;
            echo "  [{$id}] ─  {$nombre_corto} (sin cambios)\n";
        }

    } catch (Throwable $e) {
        $errores++;
        echo "  [{$id}] ❌ ERROR: " . $e->getMessage() . "\n";
    }
}

echo "------------------------------------------------------------\n\n";
echo "============================================================\n";
echo "  RESUMEN\n";
echo "============================================================\n";
echo "  Total procesados : {$total}\n";
echo "  Con cambios      : {$cambios}\n";
echo "  Sin cambios      : {$sin_cambio}\n";
echo "  Errores          : {$errores}\n";
echo "============================================================\n\n";

if ($errores === 0) {
    echo "✅ Recálculo completado correctamente.\n\n";
    echo "⚠️  NO OLVIDES: BORRA este archivo ahora.\n";
    echo "   Comando: del scripts\\recalc_all.php   (Windows)\n";
    echo "            rm scripts/recalc_all.php     (Linux/Mac)\n\n";
} else {
    echo "⚠️  Recálculo completado con {$errores} error(es). Revisa los mensajes arriba.\n\n";
}

if ($es_cli) {
    exit($errores > 0 ? 1 : 0);
}
