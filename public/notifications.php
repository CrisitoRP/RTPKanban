<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/helpers.php';
require_login();

$user = current_user();
$id_usuario = $user['id_usuario'];

// ✅ 1. LÓGICA PARA MARCAR COMO LEÍDA (Se ejecuta antes de mostrar la página)
if (isset($_GET['marcar_leida'])) {
    $id_leida = (int)$_GET['marcar_leida'];
    
    // Actualizamos la BD
    db()->prepare("
        UPDATE gestion_notificaciones 
        SET leida = TRUE 
        WHERE id_notificacion = ? AND id_usuario = ?
    ")->execute([$id_leida, $id_usuario]);
    
    // Si nos piden ir a un proyecto, redirigimos ahí
    if (isset($_GET['ir_a']) && $_GET['ir_a'] > 0) {
        header('Location: project_detail.php?id=' . (int)$_GET['ir_a']);
        exit;
    }
    
    // Si no, recargamos la página de notificaciones
    header('Location: notifications.php');
    exit;
}

// ✅ 2. FILTRO POR FECHA (Calendario)
$fecha_filtro = $_GET['fecha'] ?? null;
$where_fecha = "";
$params = [$id_usuario];

if ($fecha_filtro) {
    $where_fecha = " AND DATE(n.creado_en) = ? ";
    $params[] = $fecha_filtro;
}

// ✅ 3. CONSULTAR NOTIFICACIONES
$stmt = db()->prepare("
    SELECT n.*, p.nombre AS proyecto_nombre 
    FROM gestion_notificaciones n
    LEFT JOIN gestion_proyectos p ON p.id_proyecto = n.id_proyecto
    WHERE n.id_usuario = ? $where_fecha
    ORDER BY n.creado_en DESC
    LIMIT 200
");
$stmt->execute($params);
$notificaciones = $stmt->fetchAll();

// ✅ 4. AGRUPAR POR FECHA
$agrupadas = [];
foreach ($notificaciones as $notif) {
    $fecha_dt = new DateTime($notif['creado_en'] ?? 'now');
    $hoy = new DateTime();
    $ayer = new DateTime('yesterday');
    
    if ($fecha_dt->format('Y-m-d') === $hoy->format('Y-m-d')) {
        $grupo = 'Hoy';
    } elseif ($fecha_dt->format('Y-m-d') === $ayer->format('Y-m-d')) {
        $grupo = 'Ayer';
    } else {
        $dias = ['Sunday'=>'Domingo','Monday'=>'Lunes','Tuesday'=>'Martes','Wednesday'=>'Miércoles','Thursday'=>'Jueves','Friday'=>'Viernes','Saturday'=>'Sábado'];
        $grupo = $dias[$fecha_dt->format('l')] . ' ' . $fecha_dt->format('d/m/Y');
    }
    
    $agrupadas[$grupo][] = $notif;
}

// ✅ 5. FUNCIÓN DE ICONOS
function getIconoNotificacion($tipo) {
    switch ($tipo) {
        case 'asignacion': return '👤';
        case 'proyecto_detenido': return '⚠️';
        case 'bloqueo': return '🔒';
        case 'creacion': return '✨';
        case 'invitacion': return '✉️';
        case 'cambio_estado': return '🔄';
        default: return '🔔';
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Notificaciones · RTP</title>
<link rel="stylesheet" href="assets/css/style.css">
<style>
    .notif-wrapper { max-width: 800px; margin: 0 auto; }
    
    /* Estilos del calendario/filtro */
    .date-filter-container {
        background: #fff;
        padding: 16px 20px;
        border-radius: 12px;
        box-shadow: 0 2px 8px rgba(0,0,0,.05);
        margin-bottom: 24px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        flex-wrap: wrap;
        gap: 12px;
        border-left: 4px solid var(--rtp-verde);
    }
    .date-filter-container label {
        font-size: 11pt;
        font-weight: 700;
        color: var(--rtp-guinda);
        display: flex;
        align-items: center;
        gap: 8px;
    }
    .date-filter-input {
        padding: 8px 12px;
        border: 2px solid #e2e8f0;
        border-radius: 8px;
        font-family: inherit;
        font-size: 11pt;
        color: var(--rtp-negro);
        background: #f8fafc;
        outline: none;
        transition: all .15s;
    }
    .date-filter-input:focus {
        border-color: var(--rtp-verde);
        background: #fff;
        box-shadow: 0 0 0 3px rgba(120,190,32,.15);
    }
    .btn-clear-date {
        background: #f1f5f9;
        color: #475569;
        text-decoration: none;
        padding: 8px 14px;
        border-radius: 8px;
        font-size: 10pt;
        font-weight: 700;
        transition: all .15s;
    }
    .btn-clear-date:hover { background: #e2e8f0; color: var(--rtp-guinda); }

    /* Tarjetas y grupos */
    .notif-day-group { margin-bottom: 30px; }
    .notif-day-title {
        font-size: 12pt; font-weight: 700; color: var(--rtp-guinda);
        margin-bottom: 12px; border-bottom: 2px solid #e2e8f0; padding-bottom: 6px;
        text-transform: capitalize;
    }
    .notif-card {
        background: #fff; border-radius: 12px; padding: 16px 20px;
        box-shadow: 0 2px 8px rgba(0,0,0,.05); margin-bottom: 10px;
        display: flex; align-items: flex-start; gap: 16px;
        border-left: 4px solid #cbd5e1; transition: transform .15s ease, box-shadow .15s ease;
    }
    .notif-card:hover { transform: translateY(-2px); box-shadow: 0 6px 16px rgba(0,0,0,.08); }
    .notif-card.no-leida { background: #fbfef5; }
    
    /* Colores por tipo */
    .notif-card.tipo-asignacion { border-left-color: #266cb4; }
    .notif-card.tipo-proyecto_detenido { border-left-color: #E5074C; background: #fff5f7; }
    .notif-card.tipo-bloqueo { border-left-color: #E5074C; }
    .notif-card.tipo-creacion { border-left-color: #027a35; }
    .notif-card.tipo-invitacion { border-left-color: #F08217; }

    .notif-icon {
        font-size: 22pt; background: #f8fafc; width: 48px; height: 48px;
        border-radius: 50%; display: flex; align-items: center; justify-content: center;
        flex-shrink: 0; border: 1px solid #e2e8f0;
    }
    .notif-content { flex: 1; min-width: 0; }
    .notif-title { font-weight: 700; color: var(--rtp-negro); font-size: 11pt; margin-bottom: 4px; display: flex; align-items: center; gap: 8px;}
    .notif-title .badge-nueva { background: #78BE20; color: #fff; font-size: 7.5pt; padding: 2px 6px; border-radius: 999px; font-weight: 800; letter-spacing: 0.5px;}
    .notif-msg { color: var(--rtp-gris); font-size: 10.5pt; line-height: 1.4; margin-bottom: 6px; }
    .notif-time { font-size: 9pt; color: #94a3b8; font-weight: 600; display: flex; align-items: center; gap: 4px; }
    
    .notif-actions { display: flex; gap: 8px; margin-top: 10px; }
    .notif-btn {
        padding: 6px 12px; border-radius: 6px; font-size: 9.5pt; font-weight: 700;
        text-decoration: none; cursor: pointer; border: none; transition: all .15s;
        display: inline-flex; align-items: center; gap: 6px;
    }
    .notif-btn-primary { background: var(--rtp-verde); color: #fff; }
    .notif-btn-primary:hover { background: var(--rtp-verde-dark); }
    .notif-btn-danger { background: #E5074C; color: #fff; }
    .notif-btn-danger:hover { background: #b8063c; }
    
    .notif-empty { text-align: center; padding: 60px 20px; background: #f8fafc; border-radius: 12px; color: #94a3b8; font-style: italic; }
    .notif-empty .icon { font-size: 40pt; margin-bottom: 10px; display: block; opacity: 0.5; }
</style>
</head>
<body>
<div class="app">
    <?php include __DIR__ . '/partials/sidebar.php'; ?>

    <main class="content">
        <div class="topbar">
            <h1>Notificaciones</h1>
            <div class="topbar-logo"><img src="assets/img/logo-rtp.png" alt="RTP"></div>
        </div>

        <div class="notif-wrapper">
            
            <!-- BARRA DE FILTRO POR FECHA (Calendario) -->
            <div class="date-filter-container">
                <label for="fechaFiltro">📅 Filtrar por día:</label>
                <div style="display: flex; gap: 10px; align-items: center;">
                    <input 
                        type="date" 
                        id="fechaFiltro" 
                        class="date-filter-input" 
                        value="<?= h($fecha_filtro ?? '') ?>"
                        onchange="window.location.href='?fecha=' + this.value"
                    >
                    <?php if ($fecha_filtro): ?>
                        <a href="notifications.php" class="btn-clear-date">✕ Ver recientes</a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- LISTADO DE NOTIFICACIONES -->
            <?php if (empty($notificaciones)): ?>
                <div class="notif-empty">
                    <span class="icon">📭</span>
                    No hay notificaciones <?= $fecha_filtro ? 'para esta fecha' : 'por el momento' ?>.
                </div>
            <?php else: ?>
                <?php foreach ($agrupadas as $dia => $lista_notifs): ?>
                    <div class="notif-day-group">
                        <div class="notif-day-title"><?= h($dia) ?></div>
                        
                        <?php foreach ($lista_notifs as $n): ?>
                            <?php 
                                $tipo = $n['tipo'] ?? 'general'; 
                                $hora = (new DateTime($n['creado_en'] ?? 'now'))->format('h:i A');
                                $icono = getIconoNotificacion($tipo);
                                $es_nueva = empty($n['leida']) ? 'no-leida' : '';
                            ?>
                            <div class="notif-card <?= $es_nueva ?> tipo-<?= h($tipo) ?>">
                                <div class="notif-icon"><?= $icono ?></div>
                                <div class="notif-content">
                                    <div class="notif-title">
                                        <?= h($n['titulo']) ?>
                                        <?php if (empty($n['leida'])): ?>
                                            <span class="badge-nueva">NUEVA</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="notif-msg"><?= h($n['mensaje']) ?></div>
                                    <div class="notif-time">🕐 <?= h($hora) ?></div>
                                    
                                    <!-- Botones de acción -->
                                    <?php if (!empty($n['id_proyecto'])): ?>
                                        <div class="notif-actions">
                                            <!-- ESTE ES EL ENLACE MÁGICO QUE ACTUALIZA Y REDIRIGE -->
                                            <a href="notifications.php?marcar_leida=<?= (int)$n['id_notificacion'] ?>&ir_a=<?= (int)$n['id_proyecto'] ?>" 
                                               class="notif-btn notif-btn-primary">
                                                📂 Ir al proyecto
                                            </a>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>
</div>
</body>
</html>