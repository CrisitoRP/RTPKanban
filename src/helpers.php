<?php
require_once __DIR__ . '/db.php';

function h($s) {
    return htmlspecialchars($s ?? '', ENT_QUOTES, 'UTF-8');
}

function json_response($data, $code = 200) {
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function json_input() {
    $raw = file_get_contents('php://input');
    return json_decode($raw, true) ?: [];
}

function can_access_project($user, $id_proyecto) {
    if ($user['rol'] === 'administrador') return true;
    $stmt = db()->prepare("
        SELECT 1 FROM gestion_miembros_proyecto
        WHERE id_proyecto = ? AND id_usuario = ?
    ");
    $stmt->execute([$id_proyecto, $user['id_usuario']]);
    return (bool) $stmt->fetch();
}

function recalcular_avance_proyecto($id_proyecto) {
    $stmt = db()->prepare("SELECT calcular_avance_proyecto(?) AS avance");
    $stmt->execute([$id_proyecto]);
    $avance = (float) $stmt->fetch()['avance'];

    db()->prepare("
        UPDATE gestion_proyectos
        SET porcentaje_avance = ?, actualizado_en = CURRENT_TIMESTAMP
        WHERE id_proyecto = ?
    ")->execute([$avance, $id_proyecto]);

    return $avance;
}

function fmt_date($fecha, $conHora = false) {
    if (!$fecha) return '—';
    $ts = strtotime($fecha);
    return $conHora ? date('d/m/Y H:i', $ts) : date('d/m/Y', $ts);
}

function status_label($estado) {
    return [
        'por_hacer'    => 'Por hacer',
        'en_curso'     => 'En curso',
        'en_revision'  => 'En revisión',
        'programado'   => 'Programado',
        'completada'   => 'Completada',
        'bloqueado'    => 'Bloqueado',
    ][$estado] ?? $estado;
}

function project_status_label($estado) {
    return [
        'activo'     => 'Activo',
        'en_riesgo'  => 'En riesgo',
        'detenido'   => 'Detenido',
        'finalizado' => 'Finalizado',
        'cancelado'  => 'Cancelado',
    ][$estado] ?? $estado;
}

function priority_label($prioridad) {
    return [
        'baja'    => 'Baja',
        'media'   => 'Media',
        'alta'    => 'Alta',
        'critica' => 'Crítica',
    ][$prioridad] ?? $prioridad;
}

function generar_token($largo = 64) {
    return bin2hex(random_bytes($largo / 2));
}

function puede_gestionar($user, $nivel = 'proyecto') {
    if ($user['rol'] === 'administrador') return true;
    if ($nivel === 'proyecto' && $user['rol'] === 'responsable') return true;
    return false;
}

function enviar_correo($destinatario, $nombre_dest, $asunto, $cuerpo_html) {
    require_once __DIR__ . '/../vendor/autoload.php';
    $mail = new PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->SMTPDebug = 3;
        $mail->Debugoutput = function($str, $level) { error_log("[PHPMailer] " . trim($str)); };
        $t0 = microtime(true);
        error_log("[PHPMailer] ===== INICIO envío a $destinatario =====");
        $puerto = (int) env('MAIL_PORT', 587);
        $mail->isSMTP();
        $mail->Host       = env('MAIL_HOST', 'smtp.gmail.com');
        $mail->SMTPAuth   = true;
        $mail->Username   = env('MAIL_USER');
        $mail->Password   = env('MAIL_PASS');
        if ($puerto === 465) {
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_SMTPS;
        } else {
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        }
        $mail->Port    = $puerto;
        $mail->CharSet = 'UTF-8';
        $mail->Timeout = 15;
        $mail->SMTPKeepAlive = false;
        $mail->setFrom(env('MAIL_USER'), env('MAIL_FROM_NAME', 'RTP Kanban'));
        $mail->addAddress($destinatario, $nombre_dest);
        $mail->isHTML(true);
        $mail->Subject = $asunto;
        $mail->Body    = $cuerpo_html;
        $mail->AltBody = strip_tags($cuerpo_html);
        $tAntesDeEnviar = microtime(true);
        error_log("[PHPMailer] Setup completado en " . round(($tAntesDeEnviar - $t0) * 1000) . " ms. Enviando...");
        $mail->send();
        $t1 = microtime(true);
        error_log("[PHPMailer] ✅ Envío OK — Total: " . round($t1 - $t0, 2) . " segundos");
        error_log("[PHPMailer] ===== FIN envío a $destinatario =====");
        return true;
    } catch (Exception $e) {
        $tError = microtime(true);
        error_log("[PHPMailer] ❌ Error tras " . round($tError - $t0, 2) . " segundos: " . $mail->ErrorInfo);
        error_log("[PHPMailer] ===== FIN con error =====");
        return false;
    }
}

function registrar_historial($id_proyecto, $tipo, $accion, $descripcion, $metadata = null) {
    $user = current_user();
    $id_usuario = $user['id_usuario'] ?? null;
    try {
        $stmt = db()->prepare("
            INSERT INTO gestion_historial_proyecto
                (id_proyecto, id_usuario, tipo, accion, descripcion, metadata)
            VALUES (?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $id_proyecto, $id_usuario, $tipo, $accion, $descripcion,
            $metadata ? json_encode($metadata, JSON_UNESCAPED_UNICODE) : null
        ]);
    } catch (Exception $e) {
        error_log("Error registrando historial: " . $e->getMessage());
    }
}

function proyecto_bloqueado($id_proyecto) {
    try {
        $stmt = db()->prepare("SELECT bloqueado FROM gestion_proyectos WHERE id_proyecto = ?");
        $stmt->execute([$id_proyecto]);
        $row = $stmt->fetch();
        return $row && !empty($row['bloqueado']);
    } catch (Exception $e) {
        error_log("Error consultando bloqueo: " . $e->getMessage());
        return false;
    }
}

function bloquear_si_proyecto_bloqueado($id_proyecto) {
    if (proyecto_bloqueado($id_proyecto)) {
        json_response([
            'error' => 'El proyecto está bloqueado. No se pueden realizar cambios hasta desbloquearlo.'
        ], 403);
    }
}

/* ============================================================
   LÓGICA DE ESTADOS AUTOMÁTICOS (JERARQUÍA)
   ------------------------------------------------------------
   Nueva prioridad de estados del PROYECTO según sus actividades:
     1. en_revision  → hay algo que el admin debe revisar
     2. en_curso     → hay trabajo activo
     3. por_hacer    → hay actividades pendientes de iniciar
     4. programado   → hay actividades programadas
     5. bloqueado    → SOLO si lo único pendiente es bloqueo
     6. finalizado   → todas completadas

   Cuando hay actividades en varios estados, gana el de mayor prioridad.
   ============================================================ */
if (!function_exists('actualizar_columna_proyecto_por_jerarquia')) {
    /**
     * Recalcula la columna del proyecto según la jerarquía de sus actividades.
     *
     * @param int  $id_proyecto
     * @param bool $forzar  Si TRUE, aplica el cambio aunque esté fijado manualmente.
     * @return array
     */
    function actualizar_columna_proyecto_por_jerarquia($id_proyecto, $forzar = false) {
        if (empty($id_proyecto)) {
            return ['requiere_confirmacion' => false, 'columna_aplicada' => null];
        }

        // 1. Conteo de actividades por estado
        $stmt = db()->prepare("
            SELECT estado, COUNT(*) AS cnt
            FROM gestion_actividades
            WHERE id_proyecto = ? AND archivada = FALSE AND eliminada = FALSE
            GROUP BY estado
        ");
        $stmt->execute([$id_proyecto]);
        $conteo = [];
        foreach ($stmt->fetchAll() as $r) {
            $conteo[$r['estado']] = (int)$r['cnt'];
        }
        $total = array_sum($conteo);

        // 2. Calcular estado por jerarquía NUEVA
        //    Orden de prioridad: en_revision > en_curso > por_hacer > programado > bloqueado > finalizado
        $nuevo_estado = null;
        if ($total > 0) {
            if (!empty($conteo['en_revision'])) {
                $nuevo_estado = 'en_revision';
            } elseif (!empty($conteo['en_curso'])) {
                $nuevo_estado = 'en_curso';
            } elseif (!empty($conteo['por_hacer'])) {
                $nuevo_estado = 'sin_iniciar';
            } elseif (!empty($conteo['programado'])) {
                $nuevo_estado = 'programado';
            } elseif (!empty($conteo['bloqueado'])) {
                $nuevo_estado = 'bloqueado';
            } elseif (($conteo['completada'] ?? 0) === $total) {
                $nuevo_estado = 'finalizado';
            }
        }

        if ($nuevo_estado === null) {
            return ['requiere_confirmacion' => false, 'columna_aplicada' => null];
        }

        // 3. Leer estado actual + nombre del proyecto
        $stmt = db()->prepare("
            SELECT nombre, columna_manual, columna_fijada_manualmente, fijada_por_usuario_id
            FROM gestion_proyectos
            WHERE id_proyecto = ?
        ");
        $stmt->execute([$id_proyecto]);
        $actual = $stmt->fetch();

        if (!$actual) {
            return ['requiere_confirmacion' => false, 'columna_aplicada' => null];
        }

        // 4. Si está fijado manualmente y NO se fuerza → pedir confirmación
        if (
            !$forzar
            && !empty($actual['columna_fijada_manualmente'])
            && $actual['columna_manual'] !== $nuevo_estado
        ) {
            $nombre = '';
            if (!empty($actual['fijada_por_usuario_id'])) {
                $u = db()->prepare("SELECT nombre_completo FROM gestion_usuarios WHERE id_usuario = ?");
                $u->execute([$actual['fijada_por_usuario_id']]);
                $row = $u->fetch();
                $nombre = $row['nombre_completo'] ?? '';
            }
            return [
                'requiere_confirmacion' => true,
                'columna_actual'        => $actual['columna_manual'],
                'columna_nueva'         => $nuevo_estado,
                'fijada_por_nombre'     => $nombre,
                'nombre_proyecto'       => $actual['nombre'] ?? null,
            ];
        }

        // 5. Aplicar cambio
        db()->prepare("
            UPDATE gestion_proyectos
            SET columna_manual = ?, orden_manual = 0,
                columna_fijada_manualmente = FALSE,
                fijada_por_usuario_id = NULL, fijada_en = NULL
            WHERE id_proyecto = ?
        ")->execute([$nuevo_estado, $id_proyecto]);

        return [
            'requiere_confirmacion' => false,
            'columna_aplicada'      => $nuevo_estado,
            'nombre_proyecto'       => $actual['nombre'] ?? null,
        ];
    }
}

if (!function_exists('fijar_columna_proyecto')) {
    function fijar_columna_proyecto($id_proyecto, $columna, $orden, $id_usuario) {
        db()->prepare("
            UPDATE gestion_proyectos
            SET columna_manual = ?,
                orden_manual = ?,
                columna_fijada_manualmente = TRUE,
                fijada_por_usuario_id = ?,
                fijada_en = NOW()
            WHERE id_proyecto = ?
        ")->execute([$columna, $orden, $id_usuario, $id_proyecto]);
    }
}

if (!function_exists('desfijar_columna_proyecto')) {
    function desfijar_columna_proyecto($id_proyecto) {
        db()->prepare("
            UPDATE gestion_proyectos
            SET columna_fijada_manualmente = FALSE,
                fijada_por_usuario_id = NULL,
                fijada_en = NULL
            WHERE id_proyecto = ?
        ")->execute([$id_proyecto]);
    }
}