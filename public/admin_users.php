<?php
require_once __DIR__ . '/../src/auth.php';
require_once __DIR__ . '/../src/helpers.php';

// Acceso exclusivo para SUPERADMIN
require_superadmin();

$user = current_user();

// Mostrar TODOS los usuarios, activos e inactivos.
// No utilizamos eliminado = FALSE.
$usuarios = db()->query("
    SELECT *
    FROM gestion_usuarios
    ORDER BY creado_en DESC
")->fetchAll();

$roles = [
    'superadmin' => 'Superadministrador',
    'administrador' => 'Administrador',
    'responsable' => 'Responsable',
    'visualizador' => 'Visualizador'
];
?>
<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>SUPERADMIN · RTP</title>
<link rel="stylesheet" href="assets/css/style.css">

<style>
.superadmin-header {
    display:flex;
    justify-content:space-between;
    align-items:center;
    gap:15px;
    flex-wrap:wrap;
    margin-bottom:25px;
}

.superadmin-title {
    display:flex;
    align-items:center;
    gap:12px;
}

.superadmin-title h1 {
    margin:0;
}

.superadmin-badge {
    background:#fff3cd;
    color:#856404;
    padding:7px 13px;
    border-radius:20px;
    font-size:12px;
    font-weight:bold;
}

.superadmin-info {
    background:#f8fafc;
    border-left:4px solid #E5074C;
    padding:15px;
    margin-bottom:20px;
    border-radius:6px;
}

.role-select {
    padding:7px;
    border:1px solid #ddd;
    border-radius:6px;
    min-width:150px;
}

.btn-role {
    background:#334155;
    color:white;
    border:0;
    padding:7px 12px;
    border-radius:5px;
    cursor:pointer;
    margin-top:5px;
}

.btn-delete {
    background:#E5074C;
    color:white;
    border:0;
    padding:8px 12px;
    border-radius:5px;
    cursor:pointer;
}

.btn-create {
    background:#9F2241;
    color:white;
    border:0;
    padding:11px 17px;
    border-radius:6px;
    cursor:pointer;
}

.role-label {
    display:inline-block;
    padding:5px 9px;
    border-radius:5px;
    background:#f1f5f9;
    font-size:12px;
    font-weight:bold;
}

.modal-content {
    max-width:550px;
}

.superadmin-footer {
    margin-top:25px;
    color:#64748b;
    font-size:13px;
}

@media(max-width:768px) {
    .table {
        min-width:850px;
    }

    .content {
        overflow-x:auto;
    }
}
</style>
</head>

<body>

<div class="app">

    <main class="content">

        <div class="superadmin-header">

            <div class="superadmin-title">
                <div>
                    <h1>Gestión de usuarios</h1>
                    <span class="superadmin-badge">
                        ♛ SUPERADMIN
                    </span>
                </div>
            </div>

            <div>
                <img
                    src="assets/img/logo-rtp.png"
                    alt="RTP"
                    style="max-width:110px;"
                >
            </div>

        </div>

        <div class="superadmin-info">
            <strong>Panel exclusivo de administración</strong>
            <p style="margin:6px 0 0;">
                Desde este apartado puedes consultar, crear, modificar
                y eliminar permanentemente las cuentas de RTPKanban.
            </p>
        </div>

        <div style="margin-bottom:18px;display:flex;gap:10px;flex-wrap:wrap;">

            <button class="btn-create" onclick="nuevoUsuario()">
                + Nuevo usuario
            </button>

            <button class="btn" onclick="location.reload()">
                ↻ Actualizar usuarios
            </button>

            <a href="logout.php"
               class="btn"
               style="background:#64748b;text-decoration:none;">
                Cerrar sesión
            </a>

        </div>

        <div style="margin-bottom:12px;">
            <strong>Total de usuarios: <?= count($usuarios) ?></strong>
        </div>

        <div style="overflow-x:auto;">

            <table class="table">

                <thead>
                    <tr>
                        <th>Usuario</th>
                        <th>Correo</th>
                        <th>Rol actual</th>
                        <th>Estado</th>
                        <th>Último acceso</th>
                        <th>Cambiar rol</th>
                        <th>Acciones</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($usuarios)): ?>

                    <tr>
                        <td colspan="7"
                            style="text-align:center;padding:30px;">
                            No hay usuarios registrados.
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($usuarios as $u): ?>

                    <?php
                    $esMiCuenta =
                        ((int)$u['id_usuario'] === (int)$user['id_usuario']);

                    $rolActual = $u['rol'];
                    ?>

                    <tr>

                        <td>
                            <b><?= h($u['nombre_completo']) ?></b>

                            <?php if ($esMiCuenta): ?>
                                <br>
                                <small style="color:#64748b;">
                                    Tu cuenta
                                </small>
                            <?php endif; ?>
                        </td>

                        <td>
                            <?= h($u['correo']) ?>
                        </td>

                        <td>
                            <span class="role-label">
                                <?= h($roles[$rolActual] ?? $rolActual) ?>
                            </span>
                        </td>

                        <td>

                            <?php if (!empty($u['actividades_finalizadas'])): ?>

                                <span style="color:#027a35;">
                                    ✅ Finalizado
                                </span>

                            <?php elseif (!empty($u['activo'])): ?>

                                <span style="color:#027a35;">
                                    🟢 Activo
                                </span>

                            <?php else: ?>

                                <span style="color:#94a3b8;">
                                    ⚪ Inactivo
                                </span>

                            <?php endif; ?>

                        </td>

                        <td>
                            <?= h(fmt_date($u['ultimo_acceso'], true)) ?>
                        </td>

                        <td>

                            <?php if (!$esMiCuenta): ?>

                                <select
                                    class="role-select"
                                    id="rol_<?= (int)$u['id_usuario'] ?>"
                                >

                                    <?php foreach ($roles as $valor => $nombre): ?>

                                        <option
                                            value="<?= h($valor) ?>"
                                            <?= $rolActual === $valor ? 'selected' : '' ?>
                                        >
                                            <?= h($nombre) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                                <br>

                                <button
                                    class="btn-role"
                                    onclick="cambiarRol(<?= (int)$u['id_usuario'] ?>)"
                                >
                                    Guardar rol
                                </button>

                            <?php else: ?>

                                <small style="color:#94a3b8;">
                                    Cuenta actual
                                </small>

                            <?php endif; ?>

                        </td>

                        <td>

                            <?php if (!$esMiCuenta): ?>

                                <?php if (!empty($u['actividades_finalizadas'])): ?>

                                    <button
                                        class="btn-mini"
                                        style="background:#027a35;"
                                        onclick="reactivarUsuario(<?= (int)$u['id_usuario'] ?>)"
                                    >
                                        ♻️ Reactivar
                                    </button>

                                <?php else: ?>

                                    <button
                                        class="btn-mini"
                                        style="background:#F08217;"
                                        onclick="finalizarUsuario(<?= (int)$u['id_usuario'] ?>)"
                                    >
                                        ✅ Finalizar
                                    </button>

                                <?php endif; ?>

                                <button
                                    class="btn-delete"
                                    onclick="eliminarUsuario(<?= (int)$u['id_usuario'] ?>)"
                                >
                                    🗑️ Eliminar
                                </button>

                            <?php else: ?>

                                <span style="color:#94a3b8;">
                                    —
                                </span>

                            <?php endif; ?>

                        </td>

                    </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

        <div class="superadmin-footer">
            RTP · Sistema de Gestión de Proyectos Institucionales
        </div>

    </main>

</div>


<!-- MODAL NUEVO USUARIO -->

<div id="modalNuevoUsuario" class="modal hidden">

    <div class="modal-content">

        <span class="close"
              onclick="cerrarModal('modalNuevoUsuario')">
            ×
        </span>

        <h2>Crear nuevo usuario</h2>

        <form onsubmit="crearUsuario(event)">

            <input
                class="input"
                name="nombre_completo"
                placeholder="Nombre completo"
                required
            >

            <input
                class="input"
                name="nombre_usuario"
                placeholder="Nombre de usuario"
                required
            >

            <input
                class="input"
                type="email"
                name="correo"
                placeholder="Correo electrónico"
                required
            >

            <input
                class="input"
                type="password"
                name="contrasena"
                placeholder="Contraseña"
                required
            >

            <label style="display:block;margin:12px 0 5px;">
                Rol del usuario
            </label>

            <select class="input" name="rol" required>

                <option value="responsable">Responsable</option>
                <option value="visualizador">Visualizador</option>
                <option value="administrador">Administrador</option>
                <option value="superadmin">Superadministrador</option>

            </select>

            <button class="btn" type="submit">
                Crear usuario
            </button>

        </form>

    </div>

</div>


<!-- MODAL REASIGNACIÓN -->

<div id="modalReasignacion" class="modal hidden">

    <div class="modal-content large">

        <span class="close"
              onclick="cerrarModal('modalReasignacion')">
            ×
        </span>

        <h2>Reasignar antes de eliminar</h2>

        <p style="margin-bottom:16px;color:#55585A;">
            Antes de eliminar permanentemente al usuario,
            debes reasignar sus proyectos y actividades pendientes.
        </p>

        <div id="reasignacionBody"></div>

    </div>

</div>


<script>

/* =========================
   NUEVO USUARIO
========================= */

function nuevoUsuario() {
    document
        .getElementById('modalNuevoUsuario')
        .classList.remove('hidden');
}


async function crearUsuario(e) {

    e.preventDefault();

    const fd = new FormData(e.target);

    try {

        const res = await fetch('api/create_user.php', {
            method: 'POST',
            body: fd
        });

        const json = await res.json();

        if (!res.ok || json.error) {
            alert(json.error || 'No fue posible crear el usuario.');
            return;
        }

        alert('Usuario creado correctamente.');
        location.reload();

    } catch (error) {
        alert('Error de comunicación con el servidor.');
    }
}


/* =========================
   CAMBIAR ROL
========================= */

async function cambiarRol(id) {

    const select = document.getElementById('rol_' + id);
    const nuevoRol = select.value;

    if (!confirm(
        '¿Estás seguro de cambiar el rol de este usuario a ' +
        nuevoRol.toUpperCase() + '?'
    )) {
        return;
    }

    try {

        const res = await fetch('api/update_user_role.php', {

            method: 'POST',

            headers: {
                'Content-Type': 'application/json'
            },

            body: JSON.stringify({
                id_usuario: id,
                rol: nuevoRol
            })

        });

        const json = await res.json();

        if (!res.ok || json.error) {
            alert(json.error || 'No fue posible cambiar el rol.');
            return;
        }

        alert('Rol actualizado correctamente.');
        location.reload();

    } catch (error) {
        alert('Error de comunicación con el servidor.');
    }
}


/* =========================
   FINALIZAR USUARIO
========================= */

async function finalizarUsuario(id) {

    if (!confirm(
        '¿Marcar al usuario como actividades finalizadas?'
    )) return;

    try {

        const res = await fetch('api/finalize_user.php', {

            method: 'POST',

            headers: {
                'Content-Type': 'application/json'
            },

            body: JSON.stringify({
                id_usuario: id,
                accion: 'finalizar'
            })

        });

        const json = await res.json();

        if (!res.ok || json.error) {
            alert(json.error || 'No fue posible finalizar.');
            return;
        }

        location.reload();

    } catch (error) {
        alert('Error de comunicación.');
    }
}


/* =========================
   REACTIVAR USUARIO
========================= */

async function reactivarUsuario(id) {

    if (!confirm('¿Reactivar las actividades de este usuario?')) {
        return;
    }

    try {

        const res = await fetch('api/finalize_user.php', {

            method: 'POST',

            headers: {
                'Content-Type': 'application/json'
            },

            body: JSON.stringify({
                id_usuario: id,
                accion: 'reactivar'
            })

        });

        const json = await res.json();

        if (!res.ok || json.error) {
            alert(json.error || 'No fue posible reactivar.');
            return;
        }

        location.reload();

    } catch (error) {
        alert('Error de comunicación.');
    }
}


/* =========================
   ELIMINAR USUARIO
========================= */

async function eliminarUsuario(id) {

    if (!confirm(
        '¿Deseas revisar las consecuencias de eliminar este usuario?'
    )) return;

    try {

        const check = await fetch('api/delete_user.php', {

            method: 'POST',

            headers: {
                'Content-Type': 'application/json'
            },

            body: JSON.stringify({
                id_usuario: id,
                accion: 'check'
            })

        });

        const info = await check.json();

        if (!check.ok || info.error) {
            alert(info.error || 'No fue posible consultar el usuario.');
            return;
        }

        if (!info.requiere_reasignacion &&
            !info.requiere_nuevo_responsable) {

            const confirmar = confirm(
                '⚠️ ELIMINACIÓN PERMANENTE ⚠️\n\n' +
                'Se eliminará definitivamente la cuenta del usuario.\n\n' +
                'Esta operación no se puede deshacer.\n\n' +
                '¿Deseas continuar?'
            );

            if (!confirmar) return;

            const res = await fetch('api/delete_user.php', {

                method: 'POST',

                headers: {
                    'Content-Type': 'application/json'
                },

                body: JSON.stringify({
                    id_usuario: id,
                    accion: 'eliminar'
                })

            });

            const json = await res.json();

            if (!res.ok || json.error) {
                alert(json.error || 'No fue posible eliminar.');
                return;
            }

            alert('Usuario eliminado permanentemente.');
            location.reload();

            return;
        }

        mostrarReasignacion(id, info);

    } catch (error) {
        alert('Error de comunicación con el servidor.');
    }
}


/* =========================
   MOSTRAR REASIGNACIÓN
========================= */

async function mostrarReasignacion(id, info) {

    const body = document.getElementById('reasignacionBody');

    let html = '';

    const proyectos = info.proyectos_como_responsable || [];
    const actividades = info.actividades_asignadas || [];

    if (proyectos.length) {

        html += `
            <h3 style="color:#9F2241;margin:10px 0;">
                📁 Proyectos sin responsable
            </h3>
        `;

        proyectos.forEach(p => {

            html += `
                <div style="background:#fff3e0;padding:12px;
                            border-radius:8px;margin-bottom:8px;">

                    <b>${escapeHtml(p.nombre)}</b>

                    <div style="margin-top:8px;">
                        Nuevo responsable:

                        <select class="input"
                                id="nuevo_resp_${p.id_proyecto}">

                            <option value="">
                                — Seleccionar —
                            </option>

                        </select>
                    </div>
                </div>
            `;

        });

    }


    if (actividades.length) {

        html += `
            <h3 style="color:#9F2241;margin:20px 0 10px;">
                📌 Actividades que deben reasignarse
            </h3>
        `;

        actividades.forEach(a => {

            html += `
                <div style="background:#fde8ec;padding:12px;
                            border-radius:8px;margin-bottom:8px;">

                    <b>${escapeHtml(a.titulo)}</b>

                    <div style="font-size:12px;color:#55585A;">
                        Actividad: ${escapeHtml(a.titulo)}
                        · Proyecto: ${escapeHtml(a.proyecto)}
                        · Estado: ${escapeHtml(a.estado)}
                    </div>

                    <div style="margin-top:8px;">
                        Nuevo responsable:

                        <select class="input"
                                id="nuevo_act_${a.id_actividad}">

                            <option value="">
                                — Seleccionar —
                            </option>

                        </select>
                    </div>

                </div>
            `;

        });

    }


    html += `
        <div style="background:#fde8ec;padding:14px;
                    border-radius:8px;margin-top:16px;">

            <b style="color:#991b1b;">
                ⚠️ Eliminación permanente
            </b>

            <p style="color:#991b1b;">
                El usuario será eliminado definitivamente
                una vez completada la reasignación.
            </p>

        </div>

        <div style="margin-top:20px;text-align:right;">

            <button class="btn"
                    onclick="cerrarModal('modalReasignacion')"
                    style="background:#94a3b8;">
                Cancelar
            </button>

            <button class="btn"
                    onclick="confirmarReasignacion(${id})"
                    style="background:#E5074C;">

                Confirmar y eliminar

            </button>

        </div>
    `;

    body.innerHTML = html;

    document
        .getElementById('modalReasignacion')
        .classList.remove('hidden');


    // ============================================================
    // CARGAR USUARIOS CANDIDATOS EN LOS <select>
    // ============================================================
    try {

        const resUsers = await fetch('api/list_users.php');
        const dataUsers = await resUsers.json();

        if (!resUsers.ok || dataUsers.error) {
            alert(dataUsers.error || 'No fue posible cargar usuarios.');
            return;
        }

        // list_users.php devuelve { ok: true, usuarios: [...] }
        const users = dataUsers.usuarios || [];

        const rolesBonitos = {
            superadmin: 'Superadministrador',
            administrador: 'Administrador',
            responsable: 'Responsable',
            visualizador: 'Visualizador'
        };

        const selects = document.querySelectorAll('#reasignacionBody select');

        if (!selects.length) return;

        if (users.length === 0) {
            alert(
                'No hay otros usuarios disponibles para reasignar. ' +
                'Crea o activa otro usuario primero.'
            );
            return;
        }

        selects.forEach(sel => {

            users.forEach(u => {

                if (Number(u.id_usuario) === Number(id)) return;

                const opt = document.createElement('option');

                opt.value = u.id_usuario;

                opt.textContent = u.nombre_completo +
                    ' (' + (rolesBonitos[u.rol] || u.rol) + ')';

                sel.appendChild(opt);

            });

        });

    } catch (e) {

        console.error('Error cargando usuarios para reasignación:', e);
        alert('No fue posible cargar la lista de usuarios para reasignar.');

    }

}


/* =========================
   CONFIRMAR REASIGNACIÓN
========================= */

async function confirmarReasignacion(id) {

    const reasignaciones = [];
    const nuevos_responsables = [];

    let faltantes = 0;

    document
        .querySelectorAll('#reasignacionBody select')
        .forEach(sel => {

            if (!sel.value) {
                faltantes++;
                return;
            }

            if (sel.id.startsWith('nuevo_act_')) {

                reasignaciones.push({

                    id_actividad: sel.id.replace('nuevo_act_', ''),

                    id_usuario_nuevo: sel.value

                });

            }

            if (sel.id.startsWith('nuevo_resp_')) {

                nuevos_responsables.push({

                    id_proyecto: sel.id.replace('nuevo_resp_', ''),

                    id_usuario_nuevo: sel.value

                });

            }

        });


    if (faltantes > 0) {

        alert(
            'Debes seleccionar un nuevo responsable para todos los elementos.'
        );

        return;
    }


    if (!confirm(
        '¿Confirmas la reasignación y eliminación permanente?'
    )) return;


    try {

        const res = await fetch('api/delete_user.php', {

            method: 'POST',

            headers: {
                'Content-Type': 'application/json'
            },

            body: JSON.stringify({

                id_usuario: id,

                accion: 'reasignar_eliminar',

                reasignaciones,

                nuevos_responsables

            })

        });

        const json = await res.json();

        if (!res.ok || json.error) {

            alert(json.error || 'No fue posible eliminar al usuario.');

            return;
        }

        alert('Usuario eliminado permanentemente.');

        location.reload();

    } catch (error) {

        alert('Error de comunicación con el servidor.');

    }

}


/* =========================
   FUNCIONES AUXILIARES
========================= */

function cerrarModal(id) {

    document
        .getElementById(id)
        .classList.add('hidden');

}


function escapeHtml(s) {

    return String(s || '').replace(/[&<>"']/g, c => ({

        '&': '&amp;',
        '<': '&lt;',
        '>': '&gt;',
        '"': '&quot;',
        "'": '&#39;'

    }[c]));

}

</script>

</body>
</html>