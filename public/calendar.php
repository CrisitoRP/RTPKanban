<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/helpers.php';
require_login();

$user = current_user();
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Calendario · RTP</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.css" rel="stylesheet">
    
    <style>
        .calendar-container {
            background: #ffffff;
            padding: 24px;
            border-radius: 20px;
            box-shadow: 0 10px 30px rgba(0, 0, 0, 0.04), 0 1px 3px rgba(0, 0, 0, 0.05);
            margin-top: 20px;
            border: 1px solid #f1f5f9;
        }

        .fc .fc-toolbar {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px !important;
            gap: 15px;
        }
        .fc .fc-toolbar-title {
            font-size: 18pt !important;
            color: var(--rtp-guinda) !important;
            font-weight: 800 !important;
            letter-spacing: -0.5px;
            text-transform: capitalize;
        }
        
        /* Botones de navegación (Anterior, Siguiente, Hoy) */
        .fc .fc-button-primary {
            background-color: #ffffff !important;
            border: 1px solid #e2e8f0 !important;
            color: #475569 !important;
            font-weight: 700 !important;
            font-size: 10pt !important;
            text-transform: capitalize !important;
            padding: 8px 16px !important;
            border-radius: 10px !important;
            box-shadow: 0 1px 2px rgba(0,0,0,0.02) !important;
            transition: all 0.2s ease !important;
        }
        .fc .fc-button-primary:hover {
            background-color: #f8fafc !important;
            border-color: #cbd5e1 !important;
            color: var(--rtp-verde-dark) !important;
            transform: translateY(-1px);
        }
        .fc .fc-button-primary:not(:disabled):active, 
        .fc .fc-button-primary:not(:disabled).fc-button-active {
            background-color: var(--rtp-verde) !important;
            border-color: var(--rtp-verde) !important;
            color: white !important;
            box-shadow: 0 4px 12px rgba(120, 190, 32, 0.3) !important;
        }
        .fc .fc-button-primary:disabled {
            background-color: #f8fafc !important;
            border-color: #e2e8f0 !important;
            color: #cbd5e1 !important;
        }
        
        .fc .fc-button-group { gap: 4px; }
        .fc .fc-button-group .fc-button-primary { border-radius: 8px !important; }

        .fc-theme-standard th {
            border: none !important;
            border-bottom: 1px solid #e2e8f0 !important;
            padding: 12px 0 !important;
        }
        .fc-theme-standard td { border-color: #f1f5f9 !important; }
        .fc .fc-scrollgrid {
            border: 1px solid #e2e8f0 !important;
            border-radius: 12px;
            overflow: hidden;
        }

        .fc-col-header-cell-cushion {
            color: #64748b !important;
            font-size: 10pt !important;
            font-weight: 800 !important;
            text-transform: uppercase !important;
            letter-spacing: 0.8px !important;
        }

        .fc .fc-daygrid-day-number {
            color: #334155 !important;
            font-weight: 700 !important;
            font-size: 11pt !important;
            padding: 8px 12px !important;
            text-decoration: none !important;
        }

        .fc .fc-daygrid-day.fc-day-today {
            background-color: #ffffff !important;
            border: 2px solid var(--rtp-verde) !important;
            border-radius: 8px;
            box-shadow: inset 0 0 12px rgba(120, 190, 32, 0.1);
        }
        .fc .fc-daygrid-day.fc-day-today .fc-daygrid-day-number {
            color: var(--rtp-verde-dark) !important;
            background: var(--rtp-verde);
            color: white !important;
            border-radius: 50%;
            width: 32px;
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 4px;
            padding: 0 !important;
        }

        /* ============================================================
           DISEÑO DE LOS EVENTOS EN EL MES
           ============================================================ */
        .fc-event {
            cursor: pointer;
            padding: 3px 6px;
            font-weight: 700;
            font-size: 8.5pt;
            border-radius: 6px !important;
            border-width: 1.5px !important;
            border-style: solid !important;
            white-space: nowrap !important;
            overflow: hidden !important;
            text-overflow: ellipsis !important; /* Corta el texto con "..." */
            margin: 2px 4px !important;
            box-shadow: 0 1px 3px rgba(0,0,0,0.05) !important;
        }
        .fc-daygrid-event-dot {
            display: none !important; /* Quita el puntito feo */
        }
        
        /* Botón de "+X más" si hay demasiados eventos */
        .fc-daygrid-more-link {
            background: #f1f5f9;
            color: #475569 !important;
            font-weight: 700;
            border-radius: 4px;
            padding: 2px 6px;
            font-size: 8pt;
            text-decoration: none;
        }

        .calendar-legend {
            display: flex;
            flex-wrap: wrap;
            gap: 16px;
            margin-bottom: 20px;
            background: #ffffff;
            padding: 16px 24px;
            border-radius: 14px;
            border: 1px solid #e2e8f0;
            box-shadow: 0 2px 10px rgba(0,0,0,0.02);
        }
        .legend-item {
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 10pt;
            font-weight: 700;
            color: #475569;
        }
        .legend-dot {
            width: 16px;
            height: 16px;
            border-radius: 5px;
            display: inline-block;
            box-sizing: border-box;
            border-width: 2px;
            border-style: solid;
        }
    </style>
</head>
<body>
<div class="app">
    <?php include __DIR__ . '/partials/sidebar.php'; ?>

    <main class="content">
        <div class="topbar" style="margin-bottom: 24px; padding-bottom: 16px;">
            <div class="topbar-left">
                <h1 style="color: var(--rtp-guinda); font-size: 22pt; font-weight: 800; letter-spacing: -0.5px;">Calendario de Proyectos</h1>
                <span class="topbar-leyenda" style="color: #64748b; font-size: 11pt; margin-top: 4px;">Visualiza tus entregas, bloqueos y actividades programadas.</span>
            </div>
            <div class="topbar-logo"><img src="assets/img/logo-rtp.png" alt="RTP"></div>
        </div>

        <div class="calendar-legend">
            <div class="legend-item"><span class="legend-dot" style="border-color:#266cb4; background:#eff6ff;"></span> Inicio (Proyecto/Actividad)</div>
            <div class="legend-item"><span class="legend-dot" style="border-color:#78BE20; background:#f4ffdf;"></span> Entrega / Límite</div>
            <div class="legend-item"><span class="legend-dot" style="border-color:#F08217; background:#fff7ed;"></span> Programado</div>
            <div class="legend-item"><span class="legend-dot" style="border-color:#E5074C; background:#fef2f2;"></span> Bloqueado</div>
        </div>

        <div class="calendar-container">
            <div id="calendar"></div>
        </div>
    </main>
</div>

<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/index.global.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@6.1.8/locales-all.global.min.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var calendarEl = document.getElementById('calendar');

    var calendar = new FullCalendar.Calendar(calendarEl, {
        initialView: 'dayGridMonth',
        locale: 'es',
        headerToolbar: {
            left: 'prev,next today',
            center: 'title',
            // ✅ SOLO MES Y LISTA
            right: 'dayGridMonth,listMonth' 
        },
        buttonText: {
            today: 'Hoy',
            month: 'Mes',
            list: 'Lista'
        },
        
        // Para que no se encimen si hay muchos eventos
        dayMaxEvents: 4, 
        
        events: 'api/calendar_events.php',
        
        eventDidMount: function(info) {
            // Forzar colores
            const el = info.el;
            const bgColor = info.event.backgroundColor;
            const borderColor = info.event.borderColor;
            const textColor = info.event.textColor;

            if (bgColor) el.style.setProperty('background-color', bgColor, 'important');
            if (borderColor) el.style.setProperty('border-color', borderColor, 'important');
            if (textColor) el.style.setProperty('color', textColor, 'important');
            
            el.title = info.event.title + '\n' + (info.event.extendedProps.descripcion || '');
        },
        
        datesSet: function() {
            setTimeout(() => calendar.render(), 50);
        },

        eventClick: function(info) {
            info.jsEvent.preventDefault(); 
            if (info.event.url) window.location.href = info.event.url;
        }
    });

    calendar.render();
});
</script>
</body>
</html>