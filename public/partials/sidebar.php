<?php
// ============================================================
// DEFENSA: Garantizar que auth.php esté cargado antes de usar current_user()
// ============================================================
if (!function_exists('current_user')) {
    $rutas_posibles = [
        __DIR__ . '/../../src/auth.php',   // src/ al mismo nivel que public/
        __DIR__ . '/../src/auth.php',       // src/ dentro de public/
    ];
    foreach ($rutas_posibles as $r) {
        if (file_exists($r)) {
            require_once $r;
            break;
        }
    }
}

if (!function_exists('current_user')) {
    die('ERROR CRÍTICO: No se pudo cargar auth.php desde sidebar.php. Ruta buscada desde: ' . __DIR__);
}

$u = current_user();

// ✅ NUEVO: Consultar notificaciones no leídas del usuario
$notificaciones_no_leidas = 0;
if (function_exists('db') && $u) {
    try {
        $stmt_notif = db()->prepare("SELECT COUNT(*) FROM gestion_notificaciones WHERE id_usuario = ? AND leida = FALSE");
        $stmt_notif->execute([$u['id_usuario']]);
        $notificaciones_no_leidas = (int)$stmt_notif->fetchColumn();
    } catch (Throwable $e) {
        // Si hay un error (ej. tabla no existe), lo ignoramos para no romper el sidebar
        error_log('Error contador notificaciones: ' . $e->getMessage());
    }
}
?>
<aside class="sidebar">
    <div class="logo-header">
        <img src="assets/img/logo-rtp.png" alt="RTP">
    </div>

    <nav>
        <a href="dashboard.php">🏠 Dashboard</a>
        <a href="projects.php">📁 Proyectos</a>
        
        <!-- ✅ NUEVO: Enlace con contador de notificaciones -->
        <a href="notifications.php" style="display: flex; align-items: center; justify-content: space-between;">
            <span>🔔 Notificaciones</span>
            <?php if ($notificaciones_no_leidas > 0): ?>
                <span style="background: #E5074C; color: white; font-size: 8pt; font-weight: 800; padding: 2px 7px; border-radius: 999px;">
                    <?= $notificaciones_no_leidas ?>
                </span>
            <?php endif; ?>
        </a>
        
        <a href="calendar.php">📅 Calendario</a>

        <?php if ($u && $u['rol'] === 'superadmin'): ?>
            <a href="admin_users.php">👥 Gestión de Usuarios</a>
        <?php endif; ?>
    </nav>

    <div class="user-box">
        <span><?= h($u['nombre_completo'] ?? 'Usuario') ?></span>
        <small><?= h($u['rol'] ?? '') ?></small>
        <a href="logout.php">Cerrar sesión</a>
    </div>
</aside>