<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/helpers.php';
require_login();

$user = current_user();

// ============================================================
// FILTRO TRIMESTRE + AÑO + MODO PROYECTO
// ============================================================
$anioActual = (int) date('Y');
$mesActual  = (int) date('n');
$trimActual = (int) ceil($mesActual / 3);

$anio      = isset($_GET['anio'])      ? (int) $_GET['anio']      : $anioActual;
$trimestre = isset($_GET['trimestre']) ? (int) $_GET['trimestre'] : $trimActual;
$proyectoId = isset($_GET['proyecto']) && $_GET['proyecto'] !== '' ? (int) $_GET['proyecto'] : null;

if ($trimestre < 1 || $trimestre > 4) $trimestre = $trimActual;
if ($anio < 2000 || $anio > 2100)      $anio = $anioActual;

$mesInicio = ($trimestre - 1) * 3 + 1;
$mesFin    = $trimestre * 3;
$inicioTrim = sprintf('%04d-%02d-01 00:00:00', $anio, $mesInicio);
$finTrim    = date('Y-m-t 23:59:59', strtotime(sprintf('%04d-%02d-01', $anio, $mesFin)));

$etiquetasTrim = [
    1 => 'T1 · Ene–Mar',
    2 => 'T2 · Abr–Jun',
    3 => 'T3 · Jul–Sep',
    4 => 'T4 · Oct–Dic',
];
$etiquetaTrim = $etiquetasTrim[$trimestre] . ' ' . $anio;

// ============================================================
// PROYECTOS (SIN archivados) — filtrados por trimestre
// ============================================================
if ($user['rol'] === 'administrador') {
    $stmt = db()->prepare("
        SELECT * FROM gestion_proyectos
        WHERE archivado = FALSE AND eliminado = FALSE
          AND creado_en >= ? AND creado_en <= ?
        ORDER BY creado_en DESC
    ");
    $stmt->execute([$inicioTrim, $finTrim]);
    $proyectos = $stmt->fetchAll();
} else {
    $stmt = db()->prepare("
        SELECT p.* FROM gestion_proyectos p
        JOIN gestion_miembros_proyecto m ON m.id_proyecto = p.id_proyecto
        WHERE m.id_usuario = ? AND p.archivado = FALSE AND p.eliminado = FALSE
          AND p.creado_en >= ? AND p.creado_en <= ?
        ORDER BY p.creado_en DESC
    ");
    $stmt->execute([$user['id_usuario'], $inicioTrim, $finTrim]);
    $proyectos = $stmt->fetchAll();
}

// Modo proyecto: restringir a uno
if ($proyectoId) {
    $proyectos = array_values(array_filter($proyectos, fn($p) => (int)$p['id_proyecto'] === $proyectoId));
}

// ============================================================
// CLASIFICACIÓN CON EN_RIESGO POR INACTIVIDAD (>7 días sin cambios)
// ============================================================
function clasificar_proyecto($p) {
    // 1. Bloqueado / programado primero
    if (!empty($p['bloqueado']) || $p['columna_manual'] === 'bloqueado') return 'bloqueado';
    if ($p['columna_manual'] === 'programado') return 'programado';
    $fecha_ap = !empty($p['fecha_apertura']) ? strtotime($p['fecha_apertura']) : null;
    if ($fecha_ap && $fecha_ap > time()) return 'programado';

    // 2. Columna manual
    if (!empty($p['columna_manual'])) {
        switch ($p['columna_manual']) {
            case 'finalizado':  return 'finalizado';
            case 'en_revision': return 'en_revision';
            case 'en_curso':    return 'en_curso';
            case 'sin_iniciar': return 'sin_iniciar';
        }
    }

    // 3. Estados calculados
    if ($p['estado'] === 'finalizado' || (float)$p['porcentaje_avance'] >= 100) return 'finalizado';

    // 4. ✅ EN RIESGO por inactividad >7 días (solo si no está finalizado/bloqueado/programado)
    $ultima = $p['ultima_actividad_en'] ?? $p['actualizado_en'] ?? $p['creado_en'] ?? null;
    if ($ultima) {
        $dias = (int) floor((time() - strtotime($ultima)) / 86400);
        if ($dias > 7 && (float)$p['porcentaje_avance'] < 100) {
            return 'en_riesgo';
        }
    }

    // 5. En revisión (real, con actividades en revisión)
    if ($p['estado'] === 'en_revision') return 'en_revision';

    // 6. Sin iniciar si no hay avance
    if ((float)$p['porcentaje_avance'] == 0) return 'sin_iniciar';

    // 7. En curso (default para proyectos activos con avance)
    return 'en_curso';
}

$proyectos_por_cat = [
    'sin_iniciar' => [], 'en_curso' => [], 'en_revision' => [],
    'en_riesgo'   => [],
    'finalizado'  => [], 'programado' => [], 'bloqueado' => [],
];

foreach ($proyectos as $p) {
    $cat = clasificar_proyecto($p);
    $proyectos_por_cat[$cat][] = $p;
}

// ============================================================
// ACTIVIDADES — filtradas por trimestre (a.actualizado_en)
// ============================================================
$ids = array_column($proyectos, 'id_proyecto');
$actividades = [];
if ($ids) {
    $in = implode(',', array_fill(0, count($ids), '?'));
    $params = $ids;
    $params[] = $inicioTrim;
    $params[] = $finTrim;
    $stmt = db()->prepare("
        SELECT a.*, p.nombre AS proyecto_nombre, u.nombre_completo AS responsable_nombre
        FROM gestion_actividades a
        JOIN gestion_proyectos p ON p.id_proyecto = a.id_proyecto
        LEFT JOIN gestion_usuarios u ON u.id_usuario = a.asignado_a
        WHERE a.id_proyecto IN ($in) AND a.archivada = FALSE AND a.eliminada = FALSE
          AND a.actualizado_en >= ? AND a.actualizado_en <= ?
        ORDER BY a.fecha_limite NULLS LAST, a.creado_en DESC
    ");
    $stmt->execute($params);
    $actividades = $stmt->fetchAll();
}

$actividades_por_cat = [
    'por_hacer' => [], 'en_curso' => [], 'en_revision' => [], 'completada' => [], 'bloqueado' => [],
];

foreach ($actividades as $a) {
    $estado = $a['estado'] ?? 'por_hacer';
    if (isset($actividades_por_cat[$estado])) {
        $actividades_por_cat[$estado][] = $a;
    } else {
        $actividades_por_cat['por_hacer'][] = $a;
    }
}

// ============================================================
// CÁLCULOS (semáforo/carga)
// ============================================================
$c_semaforo = ['completadas' => 0, 'en_curso' => 0, 'en_revision' => 0, 'por_hacer' => 0, 'bloqueadas' => 0];
$c_carga    = ['verde' => 0, 'naranja' => 0, 'rojo' => 0];

$hoy  = strtotime(date('Y-m-d'));
$hoy7 = strtotime(date('Y-m-d', strtotime('+7 days')));

foreach ($actividades as $a) {
    if ($a['estado'] === 'completada') $c_semaforo['completadas']++;
    elseif ($a['estado'] === 'en_curso') $c_semaforo['en_curso']++;
    elseif ($a['estado'] === 'en_revision') $c_semaforo['en_revision']++;
    elseif ($a['estado'] === 'por_hacer') $c_semaforo['por_hacer']++;
    elseif ($a['estado'] === 'bloqueado') $c_semaforo['bloqueadas']++;

    if ($a['estado'] === 'completada') {
        $c_carga['verde']++;
    } elseif ($a['fecha_limite']) {
        $ts = strtotime($a['fecha_limite']);
        if ($ts > $hoy7) $c_carga['verde']++;
        elseif ($ts >= $hoy && $ts <= $hoy7) $c_carga['naranja']++;
        else $c_carga['rojo']++;
    }
}

// ============================================================
// AVISO DE PROYECTO DETENIDO EN MODO PROYECTO
// ============================================================
$avisoDetenido = null;
if ($proyectoId && count($proyectos) === 1) {
    $p = $proyectos[0];
    $ua = $p['ultima_actividad_en'] ?? $p['actualizado_en'] ?? $p['creado_en'];
    if ($ua) {
        $dias = (int) floor((time() - strtotime($ua)) / 86400);
        if ($dias > 7 && $p['estado'] !== 'finalizado' && (float)$p['porcentaje_avance'] < 100) {
            $avisoDetenido = ['dias' => $dias, 'nombre' => $p['nombre']];
        }
    }
}

function slim_proyectos($lista) {
    return array_map(fn($p) => [
        'id' => $p['id_proyecto'], 'nombre' => $p['nombre'], 'estado' => $p['estado'],
        'avance' => $p['porcentaje_avance'], 'fecha_fin' => $p['fecha_fin'], 'prioridad' => $p['prioridad'],
    ], $lista);
}

function slim_actividades($lista) {
    return array_map(fn($a) => [
        'id' => $a['id_actividad'], 'titulo' => $a['titulo'], 'estado' => $a['estado'],
        'proyecto_id' => $a['id_proyecto'], 'proyecto_nombre' => $a['proyecto_nombre'] ?? '—',
        'fecha_limite' => $a['fecha_limite'], 'prioridad' => $a['prioridad'],
        'responsable' => $a['responsable_nombre'] ?? 'Sin asignar'
    ], $lista);
}

$labels_proy = [
    'sin_iniciar' => 'Sin iniciar', 'en_curso' => 'En curso', 'en_revision' => 'En revisión',
    'en_riesgo'   => 'En riesgo',
    'finalizado'  => 'Finalizados', 'programado' => 'Programados', 'bloqueado' => 'Bloqueados',
];
$labels_act = [
    'por_hacer' => 'Por hacer', 'en_curso' => 'En curso', 'en_revision' => 'En revisión',
    'completada' => 'Completadas', 'bloqueado' => 'Bloqueadas',
];

$finalizados   = $proyectos_por_cat['finalizado'];
$sin_finalizar = array_merge(
    $proyectos_por_cat['en_revision'],
    $proyectos_por_cat['en_riesgo'],
    $proyectos_por_cat['bloqueado']
);
$en_curso      = array_merge($proyectos_por_cat['en_curso'], $proyectos_por_cat['sin_iniciar'], $proyectos_por_cat['programado']);

$act_completadas = $actividades_por_cat['completada'];
$act_en_curso    = array_merge($actividades_por_cat['en_curso'], $actividades_por_cat['en_revision']);
$act_no_cumplidas = $actividades_por_cat['bloqueado'];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Dashboard · RTP</title>
<link rel="stylesheet" href="assets/css/style.css">
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script src="https://cdn.jsdelivr.net/npm/jspdf@2.5.1/dist/jspdf.umd.min.js"></script>
<style>
.chart-btn { transition: all .2s ease !important; position: relative; }
.chart-btn:hover { background: var(--rtp-verde); color: white; border-color: var(--rtp-verde); transform: translateY(-2px); box-shadow: 0 6px 16px rgba(120, 190, 32, 0.35), 0 2px 6px rgba(120, 190, 32, 0.2); filter: brightness(1.05); }
.chart-btn:active { transform: translateY(0); box-shadow: 0 2px 6px rgba(120, 190, 32, 0.3), inset 0 1px 2px rgba(0, 0, 0, 0.1); }
.chart-btn:hover::after { content: attr(title); position: absolute; bottom: -32px; left: 50%; transform: translateX(-50%); background: var(--rtp-negro); color: white; font-size: 9pt; padding: 4px 10px; border-radius: 6px; white-space: nowrap; pointer-events: none; z-index: 100; box-shadow: 0 4px 10px rgba(0, 0, 0, 0.15); font-weight: 400; }
.chart-card, .ring-card { transition: all .2s ease; }
.chart-card:hover, .ring-card:hover { transform: translateY(-3px); box-shadow: 0 8px 20px rgba(120, 190, 32, 0.2), 0 2px 6px rgba(120, 190, 32, 0.12); }
body:has(.chart-card:hover) .chart-card:not(:hover), body:has(.chart-card:hover) .ring-card, body:has(.ring-card:hover) .chart-card, body:has(.ring-card:hover) .ring-card:not(:hover) { opacity: 0.65; filter: grayscale(20%); }
body:has(.chart-card:hover) .chart-card:hover, body:has(.ring-card:hover) .ring-card:hover { opacity: 1; filter: none; }

.ring-legend span, .chart-legend span { transition: transform .25s cubic-bezier(0.34, 1.56, 0.64, 1), background-color .2s ease, color .2s ease, box-shadow .2s ease; cursor: pointer; display: inline-block; padding: 2px 6px; border-radius: 6px; margin: 2px; }
.ring-legend span:hover, .chart-legend span:hover { background: #ecf9d9; color: var(--rtp-verde-dark); transform: scale(1.04); box-shadow: 0 2px 6px rgba(120, 190, 32, 0.15); }

.chart-card.loading canvas { opacity: 0; transition: opacity .2s ease; }
.chart-card.loading::after { content: ''; position: absolute; inset: 60px 20px 20px; border-radius: 10px; background: linear-gradient(90deg, #f1f5f9 25%, #e2e8f0 50%, #f1f5f9 75%); background-size: 200% 100%; animation: shimmer 1.4s infinite; pointer-events: none; }
@keyframes shimmer { 0% { background-position: 200% 0; } 100% { background-position: -200% 0; } }

.chart-card, .ring-card {
    display: flex;
    flex-direction: column;
    height: 420px;
    position: relative;
    background: #fff;
    border-radius: 10px;
    padding: 15px;
    box-shadow: 0 2px 8px rgba(0,0,0,.06);
}

.chart-header {
    flex: 0 0 auto;
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 10px;
}

.chart-canvas-wrapper {
    position: relative;
    flex: 1 1 auto;
    width: 100%;
    min-height: 0;
    display: flex;
    justify-content: center;
    align-items: center;
}

.chart-canvas-wrapper canvas {
    width: 100% !important;
    height: 100% !important;
}

.dash-toolbar { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; margin: 0 0 16px; padding: 10px 14px; background: #fff; border-radius: 10px; box-shadow: 0 2px 8px rgba(0,0,0,.06); }
.dash-toolbar label { font-size: 10pt; color: #475569; font-weight: 600; }
.dash-toolbar select { padding: 6px 10px; border-radius: 8px; border: 1px solid #cbd5e1; font-size: 10pt; background: #fff; }
.dash-toolbar .btn-export { margin-left: auto; }
.dash-toolbar .badge-trim { background: #ecf9d9; color: var(--rtp-verde-dark); padding: 4px 10px; border-radius: 999px; font-size: 9pt; font-weight: 700; }
.breadcrumb { display: flex; gap: 8px; align-items: center; margin: 0 0 12px; font-size: 10pt; color: #475569; }
.breadcrumb a { color: var(--rtp-verde-dark); text-decoration: none; font-weight: 600; }
.breadcrumb a:hover { text-decoration: underline; }
.aviso-detenido { margin: 0 0 16px; padding: 10px 14px; border-radius: 10px; background: #fff4e6; border: 1px solid #F08217; color: #8a4b00; font-size: 10pt; font-weight: 600; }

.rings, .charts-grid {
    display: grid;
    gap: 20px;
    margin-bottom: 20px;
}
.rings { grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); }
.charts-grid { grid-template-columns: repeat(auto-fit, minmax(400px, 1fr)); }
</style>
</head>
<body>
<div class="app">
    <?php include __DIR__ . '/partials/sidebar.php'; ?>

    <main class="content">
        <div class="topbar">
            <h1>Dashboard</h1>
            <div class="topbar-logo"><img src="assets/img/logo-rtp.png" alt="RTP"></div>
        </div>

        <form class="dash-toolbar" method="get" id="filtrosForm">
            <?php if ($proyectoId): ?>
                <input type="hidden" name="proyecto" value="<?= (int)$proyectoId ?>">
            <?php endif; ?>
            <label for="anio">Año</label>
            <select name="anio" id="anio" onchange="document.getElementById('filtrosForm').submit()">
                <?php for ($y = $anioActual + 1; $y >= $anioActual - 5; $y--): ?>
                    <option value="<?= $y ?>" <?= $y === $anio ? 'selected' : '' ?>><?= $y ?></option>
                <?php endfor; ?>
            </select>
            <label for="trimestre">Trimestre</label>
            <select name="trimestre" id="trimestre" onchange="document.getElementById('filtrosForm').submit()">
                <?php foreach ($etiquetasTrim as $t => $lbl): ?>
                    <option value="<?= $t ?>" <?= $t === $trimestre ? 'selected' : '' ?>><?= $lbl ?></option>
                <?php endforeach; ?>
            </select>
            <span class="badge-trim"><?= htmlspecialchars($etiquetaTrim) ?></span>
            <button type="button" class="btn btn-export" onclick="exportTrimestrePDF()" title="Exportar dashboard del trimestre">📄 Exportar trimestre</button>
        </form>

        <?php if ($proyectoId && count($proyectos) === 1): ?>
            <div class="breadcrumb">
                <a href="?anio=<?= $anio ?>&trimestre=<?= $trimestre ?>">← Volver a vista general</a>
                <span>·</span>
                <span>Proyecto: <b><?= htmlspecialchars($proyectos[0]['nombre']) ?></b></span>
            </div>
        <?php endif; ?>

        <?php if ($avisoDetenido): ?>
            <div class="aviso-detenido">
                ⚠ Este proyecto lleva <b><?= (int)$avisoDetenido['dias'] ?> días</b> sin cambios.
            </div>
        <?php endif; ?>

        <div class="rings">
            <div class="ring-card" data-chart="anillo-proyectos">
                <div class="chart-header">
                    <h3>Proyectos</h3>
                    <div class="chart-actions">
                        <button class="chart-btn" onclick="downloadChart('anillo-proyectos')" title="Descargar PDF">⬇</button>
                        <button class="chart-btn" onclick="showInfo('anillo-proyectos')" title="Información">i</button>
                    </div>
                </div>
                <div class="chart-canvas-wrapper">
                    <canvas id="ringProjects"></canvas>
                </div>
                <div class="ring-legend">
                    <?php foreach ($labels_proy as $cat => $label): ?>
                        <span data-cat="<?= $cat ?>">
                            <i style="display:inline-block;width:10px;height:10px;border-radius:50%;background:<?= match($cat) {
                                'sin_iniciar' => '#94a3b8', 'en_curso' => '#266cb4', 'en_revision' => '#FDC60A',
                                'en_riesgo'   => '#E5074C',
                                'finalizado' => '#027a35', 'programado' => '#F08217', 'bloqueado' => '#E5074C',
                            } ?>;"></i>
                            <?= $label ?> (<?= count($proyectos_por_cat[$cat]) ?>)
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="ring-card" data-chart="anillo-actividades">
                <div class="chart-header">
                    <h3>Actividades</h3>
                    <div class="chart-actions">
                        <button class="chart-btn" onclick="downloadChart('anillo-actividades')" title="Descargar PDF">⬇</button>
                        <button class="chart-btn" onclick="showInfo('anillo-actividades')" title="Información">i</button>
                    </div>
                </div>
                <div class="chart-canvas-wrapper">
                    <canvas id="ringActivities"></canvas>
                </div>
                <div class="ring-legend">
                    <?php foreach ($labels_act as $cat => $label): ?>
                        <span data-cat="<?= $cat ?>">
                            <i style="display:inline-block;width:10px;height:10px;border-radius:50%;background:<?= match($cat) {
                                'por_hacer' => '#94a3b8', 'en_curso' => '#266cb4', 'en_revision' => '#FDC60A',
                                'completada' => '#027a35', 'bloqueado' => '#E5074C',
                            } ?>;"></i>
                            <?= $label ?> (<?= count($actividades_por_cat[$cat]) ?>)
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div class="charts-grid">
            <div class="chart-card" data-chart="semaforo-proyecto">
                <div class="chart-header">
                    <h3>Semáforo por proyecto</h3>
                    <div class="chart-actions">
                        <button class="chart-btn" onclick="downloadChart('semaforo-proyecto')" title="Descargar PDF">⬇</button>
                        <button class="chart-btn" onclick="showInfo('semaforo-proyecto')" title="Información">i</button>
                    </div>
                </div>
                <div class="chart-canvas-wrapper">
                    <canvas id="chartSemaforo"></canvas>
                </div>
                <div class="chart-legend" id="legend-semaforo">
                    <span data-legend="completadas"><i style="background:#027a35"></i> Completadas (<?= $c_semaforo['completadas'] ?>)</span>
                    <span data-legend="en_curso"><i style="background:#266cb4"></i> En curso (<?= $c_semaforo['en_curso'] ?>)</span>
                    <span data-legend="en_revision"><i style="background:#FDC60A"></i> En revisión (<?= $c_semaforo['en_revision'] ?>)</span>
                    <span data-legend="por_hacer"><i style="background:#B1B1B1"></i> Por hacer (<?= $c_semaforo['por_hacer'] ?>)</span>
                    <span data-legend="bloqueadas"><i style="background:#E5074C"></i> Bloqueadas (<?= $c_semaforo['bloqueadas'] ?>)</span>
                </div>
            </div>

            <div class="chart-card" data-chart="carga-proyecto">
                <div class="chart-header">
                    <h3>Carga por proyecto</h3>
                    <div class="chart-actions">
                        <button class="chart-btn" onclick="downloadChart('carga-proyecto')" title="Descargar PDF">⬇</button>
                        <button class="chart-btn" onclick="showInfo('carga-proyecto')" title="Información">i</button>
                    </div>
                </div>
                <div class="chart-canvas-wrapper">
                    <canvas id="chartCarga"></canvas>
                </div>
                <div class="chart-legend" id="legend-carga">
                    <span data-legend="carga_verde"><i style="background:#027a35"></i> Entregadas o +1 semana (<?= $c_carga['verde'] ?>)</span>
                    <span data-legend="carga_naranja"><i style="background:#F08217"></i> Queda ≤ 1 semana (<?= $c_carga['naranja'] ?>)</span>
                    <span data-legend="carga_rojo"><i style="background:#E5074C"></i> Fecha límite vencida (<?= $c_carga['rojo'] ?>)</span>
                </div>
            </div>
        </div>

        <div class="charts-grid">
            <div class="chart-card" data-chart="avance-tiempo">
                <div class="chart-header">
                    <h3>Avance contra tiempo</h3>
                    <div class="chart-actions">
                        <button class="chart-btn" onclick="downloadChart('avance-tiempo')" title="Descargar PDF">⬇</button>
                        <button class="chart-btn" onclick="showInfo('avance-tiempo')" title="Información">i</button>
                    </div>
                </div>
                <div class="chart-canvas-wrapper">
                    <canvas id="chartAvanceTiempo"></canvas>
                </div>
                <div class="chart-legend">
                    <span><i style="background:#78BE20"></i> Avance real</span>
                    <span><i style="background:#F08217"></i> Tiempo transcurrido</span>
                </div>
            </div>

            <div class="chart-card" data-chart="ultimo-acceso">
                <div class="chart-header">
                    <h3>Último acceso de responsables</h3>
                    <div class="chart-actions">
                        <button class="chart-btn" onclick="downloadChart('ultimo-acceso')" title="Descargar PDF">⬇</button>
                        <button class="chart-btn" onclick="showInfo('ultimo-acceso')" title="Información">i</button>
                    </div>
                </div>
                <div class="chart-canvas-wrapper">
                    <canvas id="chartUltimoAcceso"></canvas>
                </div>
                <div class="chart-legend" id="legend-acceso">
                    <span data-legend="acceso_verde"><i style="background:#027a35"></i> ≤ 7 días</span>
                    <span data-legend="acceso_naranja"><i style="background:#F08217"></i> 8-14 días</span>
                    <span data-legend="acceso_rojo"><i style="background:#E5074C"></i> > 14 días</span>
                </div>
            </div>
        </div>

        <?php if (!$proyectoId): ?>
        <div class="chart-card full" data-chart="proyectos-detenidos">
            <div class="chart-header">
                <h3>Proyectos detenidos</h3>
                <div class="chart-actions">
                    <button class="chart-btn" onclick="downloadChart('proyectos-detenidos')" title="Descargar PDF">⬇</button>
                    <button class="chart-btn" onclick="showInfo('proyectos-detenidos')" title="Información">i</button>
                </div>
            </div>
            <div id="listaDetenidos" class="stalled-list">
                <p class="empty-msg">Cargando...</p>
            </div>
        </div>
        <?php endif; ?>

    </main>
</div>

<div id="listModal" class="modal hidden">
    <div class="modal-content large">
        <span class="close" onclick="closeListModal()">×</span>
        <h2 id="listTitle">Proyectos</h2>
        <div id="listBody" class="list-body"></div>
    </div>
</div>

<div id="infoModal" class="modal hidden">
    <div class="modal-content">
        <span class="close" onclick="closeInfoModal()">×</span>
        <h2 id="infoTitle">Información</h2>
        <div id="infoBody" class="info-body"></div>
    </div>
</div>

<script>
window.DASH_META = {
    anio: <?= (int)$anio ?>,
    trimestre: <?= (int)$trimestre ?>,
    etiqueta: <?= json_encode($etiquetaTrim, JSON_UNESCAPED_UNICODE) ?>,
    proyecto: <?= $proyectoId ? (int)$proyectoId : 'null' ?>,
    modo: <?= $proyectoId ? "'proyecto'" : "'general'" ?>
};

window.DASH_DATA = {
    proyectos: {
        sin_iniciar: <?= count($proyectos_por_cat['sin_iniciar']) ?>,
        en_curso:    <?= count($proyectos_por_cat['en_curso']) ?>,
        en_revision: <?= count($proyectos_por_cat['en_revision']) ?>,
        en_riesgo:   <?= count($proyectos_por_cat['en_riesgo']) ?>,
        finalizado:  <?= count($proyectos_por_cat['finalizado']) ?>,
        programado:  <?= count($proyectos_por_cat['programado']) ?>,
        bloqueado:   <?= count($proyectos_por_cat['bloqueado']) ?>,

        finalizadosList:   <?= json_encode(slim_proyectos($proyectos_por_cat['finalizado']), JSON_UNESCAPED_UNICODE) ?>,
        sinFinalizarList:  <?= json_encode(slim_proyectos($sin_finalizar), JSON_UNESCAPED_UNICODE) ?>,
        enCursoList:       <?= json_encode(slim_proyectos($en_curso), JSON_UNESCAPED_UNICODE) ?>,

        sin_iniciarList:   <?= json_encode(slim_proyectos($proyectos_por_cat['sin_iniciar']), JSON_UNESCAPED_UNICODE) ?>,
        en_cursoList:      <?= json_encode(slim_proyectos($proyectos_por_cat['en_curso']), JSON_UNESCAPED_UNICODE) ?>,
        en_revisionList:   <?= json_encode(slim_proyectos($proyectos_por_cat['en_revision']), JSON_UNESCAPED_UNICODE) ?>,
        en_riesgoList:     <?= json_encode(slim_proyectos($proyectos_por_cat['en_riesgo']), JSON_UNESCAPED_UNICODE) ?>,
        programadoList:    <?= json_encode(slim_proyectos($proyectos_por_cat['programado']), JSON_UNESCAPED_UNICODE) ?>,
        bloqueadoList:     <?= json_encode(slim_proyectos($proyectos_por_cat['bloqueado']), JSON_UNESCAPED_UNICODE) ?>
    },
    actividades: {
        por_hacer:   <?= count($actividades_por_cat['por_hacer']) ?>,
        en_curso:    <?= count($actividades_por_cat['en_curso']) ?>,
        en_revision: <?= count($actividades_por_cat['en_revision']) ?>,
        completada:  <?= count($actividades_por_cat['completada']) ?>,
        bloqueado:   <?= count($actividades_por_cat['bloqueado']) ?>,

        completadasList:  <?= json_encode(slim_actividades($act_completadas), JSON_UNESCAPED_UNICODE) ?>,
        enCursoList:      <?= json_encode(slim_actividades($act_en_curso), JSON_UNESCAPED_UNICODE) ?>,
        noCumplidasList:  <?= json_encode(slim_actividades($act_no_cumplidas), JSON_UNESCAPED_UNICODE) ?>,

        por_hacerList:    <?= json_encode(slim_actividades($actividades_por_cat['por_hacer']), JSON_UNESCAPED_UNICODE) ?>,
        en_cursoList:     <?= json_encode(slim_actividades($actividades_por_cat['en_curso']), JSON_UNESCAPED_UNICODE) ?>,
        en_revisionList:  <?= json_encode(slim_actividades($actividades_por_cat['en_revision']), JSON_UNESCAPED_UNICODE) ?>,
        completadaList:   <?= json_encode(slim_actividades($actividades_por_cat['completada']), JSON_UNESCAPED_UNICODE) ?>,
        bloqueadoList:    <?= json_encode(slim_actividades($actividades_por_cat['bloqueado']), JSON_UNESCAPED_UNICODE) ?>
    },
    todasList: <?= json_encode(slim_actividades($actividades), JSON_UNESCAPED_UNICODE) ?>
};
</script>
<script src="assets/js/dashboard.js"></script>
</body>
</html>