-- ============================================================
-- SISTEMA KANBAN RTP · Base de datos completa
-- ============================================================

-- ============================================================
-- TABLA: gestion_usuarios
-- ============================================================
CREATE TABLE gestion_usuarios (
    id_usuario SERIAL PRIMARY KEY,
    nombre_usuario VARCHAR(80) UNIQUE NOT NULL,
    correo VARCHAR(150) UNIQUE NOT NULL,
    hash_contrasena VARCHAR(255) NOT NULL,
    nombre_completo VARCHAR(150) NOT NULL,
    rol VARCHAR(20) NOT NULL DEFAULT 'visualizador'
        CHECK (rol IN ('administrador','responsable','visualizador')),
    activo BOOLEAN DEFAULT TRUE,
    url_avatar VARCHAR(255),
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_gestion_usuarios_correo ON gestion_usuarios(correo);
CREATE INDEX idx_gestion_usuarios_rol ON gestion_usuarios(rol);

-- ============================================================
-- TABLA: gestion_proyectos
-- ============================================================
CREATE TABLE gestion_proyectos (
    id_proyecto SERIAL PRIMARY KEY,
    nombre VARCHAR(200) NOT NULL,
    descripcion TEXT,
    fecha_inicio DATE,
    fecha_fin DATE,
    estado VARCHAR(20) DEFAULT 'activo'
        CHECK (estado IN ('activo','en_riesgo','detenido','finalizado','cancelado')),
    prioridad VARCHAR(20) DEFAULT 'media'
        CHECK (prioridad IN ('baja','media','alta','critica')),
    id_responsable INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    creado_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    porcentaje_avance NUMERIC(5,2) DEFAULT 0,
    ultima_actividad_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_gestion_proyectos_estado ON gestion_proyectos(estado);
CREATE INDEX idx_gestion_proyectos_responsable ON gestion_proyectos(id_responsable);

-- ============================================================
-- TABLA: gestion_miembros_proyecto
-- ============================================================
CREATE TABLE gestion_miembros_proyecto (
    id_miembro SERIAL PRIMARY KEY,
    id_proyecto INTEGER NOT NULL REFERENCES gestion_proyectos(id_proyecto) ON DELETE CASCADE,
    id_usuario INTEGER NOT NULL REFERENCES gestion_usuarios(id_usuario) ON DELETE CASCADE,
    rol_miembro VARCHAR(20) NOT NULL
        CHECK (rol_miembro IN ('administrador','responsable','visualizador')),
    se_unio_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (id_proyecto, id_usuario)
);

CREATE INDEX idx_gestion_miembros_proyecto ON gestion_miembros_proyecto(id_proyecto);
CREATE INDEX idx_gestion_miembros_usuario ON gestion_miembros_proyecto(id_usuario);

-- ============================================================
-- TABLA: gestion_invitaciones
-- ============================================================
CREATE TABLE gestion_invitaciones (
    id_invitacion SERIAL PRIMARY KEY,
    id_proyecto INTEGER NOT NULL REFERENCES gestion_proyectos(id_proyecto) ON DELETE CASCADE,
    correo VARCHAR(150) NOT NULL,
    rol_miembro VARCHAR(20) NOT NULL
        CHECK (rol_miembro IN ('administrador','responsable','visualizador')),
    token VARCHAR(255) UNIQUE NOT NULL,
    estado VARCHAR(20) DEFAULT 'pendiente'
        CHECK (estado IN ('pendiente','aceptada','rechazada','expirada')),
    expira_en TIMESTAMP NOT NULL,
    creado_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    aceptado_en TIMESTAMP
);

CREATE INDEX idx_gestion_invitaciones_correo ON gestion_invitaciones(correo);
CREATE INDEX idx_gestion_invitaciones_token ON gestion_invitaciones(token);

-- ============================================================
-- TABLA: gestion_actividades
-- ============================================================
CREATE TABLE gestion_actividades (
    id_actividad SERIAL PRIMARY KEY,
    id_proyecto INTEGER NOT NULL REFERENCES gestion_proyectos(id_proyecto) ON DELETE CASCADE,
    titulo VARCHAR(200) NOT NULL,
    descripcion TEXT,
    estado VARCHAR(20) DEFAULT 'por_hacer'
        CHECK (estado IN ('por_hacer','en_curso','en_revision','completada','bloqueado')),
    prioridad VARCHAR(20) DEFAULT 'media'
        CHECK (prioridad IN ('baja','media','alta','critica')),
    asignado_a INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    fecha_limite DATE,
    posicion INTEGER DEFAULT 0,

    -- Bloqueo
    bloqueado_en TIMESTAMP,
    bloqueado_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    motivo_bloqueo TEXT,
    desbloqueado_en TIMESTAMP,
    desbloqueado_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,

    -- Flujo de revisión
    enviada_revision_en TIMESTAMP,
    enviada_revision_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    aprobada_en TIMESTAMP,
    aprobada_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,

    creado_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    actualizado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_gestion_actividades_proyecto ON gestion_actividades(id_proyecto);
CREATE INDEX idx_gestion_actividades_estado ON gestion_actividades(estado);
CREATE INDEX idx_gestion_actividades_asignado ON gestion_actividades(asignado_a);

-- ============================================================
-- TABLA: gestion_historial_bloqueos_actividad
-- ============================================================
CREATE TABLE gestion_historial_bloqueos_actividad (
    id_bloqueo SERIAL PRIMARY KEY,
    id_actividad INTEGER NOT NULL REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    accion VARCHAR(20) NOT NULL
        CHECK (accion IN ('bloqueo','desbloqueo')),
    motivo TEXT,
    fecha_limite_anterior DATE,
    fecha_limite_nueva DATE,
    realizado_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_gestion_hist_bloqueos_actividad
    ON gestion_historial_bloqueos_actividad(id_actividad);

-- ============================================================
-- TABLA: gestion_comentarios_actividad
-- ============================================================
CREATE TABLE gestion_comentarios_actividad (
    id_comentario SERIAL PRIMARY KEY,
    id_actividad INTEGER NOT NULL REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    id_usuario INTEGER NOT NULL REFERENCES gestion_usuarios(id_usuario) ON DELETE CASCADE,
    contenido TEXT NOT NULL,
    es_nota_admin BOOLEAN DEFAULT FALSE,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_gestion_comentarios_actividad
    ON gestion_comentarios_actividad(id_actividad);

-- ============================================================
-- TABLA: gestion_adjuntos_actividad
-- ============================================================
CREATE TABLE gestion_adjuntos_actividad (
    id_adjunto SERIAL PRIMARY KEY,
    id_actividad INTEGER NOT NULL REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    tipo VARCHAR(20) NOT NULL
        CHECK (tipo IN ('archivo','imagen','enlace')),
    nombre_archivo VARCHAR(255),
    ruta_archivo VARCHAR(500),
    url_externa VARCHAR(1000),
    tipo_mime VARCHAR(100),
    tamano_archivo INTEGER,
    subido_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    subido_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_gestion_adjuntos_actividad
    ON gestion_adjuntos_actividad(id_actividad);

-- ============================================================
-- TABLA: gestion_historial_actividad
-- ============================================================
CREATE TABLE gestion_historial_actividad (
    id_historial SERIAL PRIMARY KEY,
    id_actividad INTEGER NOT NULL REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    id_usuario INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    accion VARCHAR(100) NOT NULL,
    valor_anterior TEXT,
    valor_nuevo TEXT,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_gestion_historial_actividad
    ON gestion_historial_actividad(id_actividad);

-- ============================================================
-- TABLA: gestion_historial_estado_proyecto
-- ============================================================
CREATE TABLE gestion_historial_estado_proyecto (
    id_historial SERIAL PRIMARY KEY,
    id_proyecto INTEGER NOT NULL REFERENCES gestion_proyectos(id_proyecto) ON DELETE CASCADE,
    id_usuario INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    estado_anterior VARCHAR(20),
    estado_nuevo VARCHAR(20),
    avance_anterior NUMERIC(5,2),
    avance_nuevo NUMERIC(5,2),
    comentario TEXT,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_gestion_hist_proyecto
    ON gestion_historial_estado_proyecto(id_proyecto);

-- ============================================================
-- TABLA: gestion_notificaciones
-- ============================================================
CREATE TABLE gestion_notificaciones (
    id_notificacion SERIAL PRIMARY KEY,
    id_usuario INTEGER NOT NULL REFERENCES gestion_usuarios(id_usuario) ON DELETE CASCADE,
    id_proyecto INTEGER REFERENCES gestion_proyectos(id_proyecto) ON DELETE CASCADE,
    id_actividad INTEGER REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    tipo VARCHAR(40) NOT NULL,
    titulo VARCHAR(200) NOT NULL,
    mensaje TEXT NOT NULL,
    leida BOOLEAN DEFAULT FALSE,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_gestion_notificaciones_usuario ON gestion_notificaciones(id_usuario);
CREATE INDEX idx_gestion_notificaciones_leida ON gestion_notificaciones(leida);

-- ============================================================
-- TABLA: gestion_eventos_calendario
-- ============================================================
CREATE TABLE gestion_eventos_calendario (
    id_evento SERIAL PRIMARY KEY,
    id_usuario INTEGER NOT NULL REFERENCES gestion_usuarios(id_usuario) ON DELETE CASCADE,
    id_proyecto INTEGER REFERENCES gestion_proyectos(id_proyecto) ON DELETE CASCADE,
    id_actividad INTEGER REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    titulo VARCHAR(200) NOT NULL,
    descripcion TEXT,
    fecha_evento DATE NOT NULL,
    color VARCHAR(20) DEFAULT '#3788d8',
    tipo_evento VARCHAR(20) DEFAULT 'personalizado'
        CHECK (tipo_evento IN ('proyecto','actividad','personalizado')),
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX idx_gestion_eventos_usuario ON gestion_eventos_calendario(id_usuario);
CREATE INDEX idx_gestion_eventos_fecha ON gestion_eventos_calendario(fecha_evento);

-- ============================================================
-- TABLA: gestion_instantaneas_avance
-- ============================================================
CREATE TABLE gestion_instantaneas_avance (
    id_instantanea SERIAL PRIMARY KEY,
    id_proyecto INTEGER NOT NULL REFERENCES gestion_proyectos(id_proyecto) ON DELETE CASCADE,
    porcentaje_avance NUMERIC(5,2) NOT NULL,
    fecha DATE DEFAULT CURRENT_DATE,
    UNIQUE (id_proyecto, fecha)
);

CREATE INDEX idx_gestion_instantaneas_proyecto
    ON gestion_instantaneas_avance(id_proyecto);

-- ============================================================
-- FUNCIÓN: calcular avance del proyecto
-- ============================================================
CREATE OR REPLACE FUNCTION calcular_avance_proyecto(p_id_proyecto INTEGER)
RETURNS NUMERIC AS $$
DECLARE
    total INTEGER;
    suma NUMERIC := 0;
BEGIN
    SELECT COUNT(*) INTO total
    FROM gestion_actividades
    WHERE id_proyecto = p_id_proyecto;

    IF total = 0 THEN RETURN 0; END IF;

    SELECT COALESCE(SUM(
        CASE estado
            WHEN 'por_hacer'   THEN 0
            WHEN 'en_curso'    THEN 50
            WHEN 'en_revision' THEN 80
            WHEN 'completada'  THEN 100
            WHEN 'bloqueado'   THEN 0
            ELSE 0
        END
    ), 0) INTO suma
    FROM gestion_actividades
    WHERE id_proyecto = p_id_proyecto;

    RETURN ROUND(suma / total, 2);
END;
$$ LANGUAGE plpgsql;

-- ============================================================
-- TRIGGER: recalcular avance automáticamente
-- ============================================================
CREATE OR REPLACE FUNCTION fn_actualizar_avance_proyecto()
RETURNS TRIGGER AS $$
BEGIN
    UPDATE gestion_proyectos
    SET porcentaje_avance = calcular_avance_proyecto(COALESCE(NEW.id_proyecto, OLD.id_proyecto)),
        ultima_actividad_en = CURRENT_TIMESTAMP,
        actualizado_en = CURRENT_TIMESTAMP
    WHERE id_proyecto = COALESCE(NEW.id_proyecto, OLD.id_proyecto);
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_actividad_avance
AFTER INSERT OR UPDATE OR DELETE ON gestion_actividades
FOR EACH ROW EXECUTE FUNCTION fn_actualizar_avance_proyecto();

-- ============================================================
-- TRIGGER: historial de actividad (cambio de estado)
-- ============================================================
CREATE OR REPLACE FUNCTION fn_historial_actividad()
RETURNS TRIGGER AS $$
BEGIN
    IF TG_OP = 'UPDATE' AND OLD.estado <> NEW.estado THEN
        INSERT INTO gestion_historial_actividad
            (id_actividad, id_usuario, accion, valor_anterior, valor_nuevo)
        VALUES
            (NEW.id_actividad, NEW.asignado_a, 'cambio_estado',
             OLD.estado::TEXT, NEW.estado::TEXT);
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_historial_actividad
AFTER UPDATE ON gestion_actividades
FOR EACH ROW EXECUTE FUNCTION fn_historial_actividad();

-- ============================================================
-- TRIGGER: historial de proyecto
-- ============================================================
CREATE OR REPLACE FUNCTION fn_historial_proyecto()
RETURNS TRIGGER AS $$
BEGIN
    IF TG_OP = 'UPDATE' AND OLD.estado <> NEW.estado THEN
        INSERT INTO gestion_historial_estado_proyecto
            (id_proyecto, estado_anterior, estado_nuevo,
             avance_anterior, avance_nuevo)
        VALUES
            (NEW.id_proyecto, OLD.estado, NEW.estado,
             OLD.porcentaje_avance, NEW.porcentaje_avance);
    END IF;
    RETURN NEW;
END;
$$ LANGUAGE plpgsql;

CREATE TRIGGER trg_historial_proyecto
AFTER UPDATE ON gestion_proyectos
FOR EACH ROW EXECUTE FUNCTION fn_historial_proyecto();

-- ============================================================
-- VISTAS DE APOYO
-- ============================================================
CREATE OR REPLACE VIEW vista_resumen_proyectos AS
SELECT
    estado,
    COUNT(*) AS total,
    ROUND(AVG(porcentaje_avance), 2) AS avance_promedio
FROM gestion_proyectos
GROUP BY estado;

CREATE OR REPLACE VIEW vista_resumen_actividades AS
SELECT
    id_proyecto,
    estado,
    COUNT(*) AS total
FROM gestion_actividades
GROUP BY id_proyecto, estado;

CREATE OR REPLACE VIEW vista_proyectos_detenidos AS
SELECT *
FROM gestion_proyectos
WHERE estado IN ('activo', 'en_riesgo')
  AND ultima_actividad_en < NOW() - INTERVAL '7 days';

INSERT INTO gestion_usuarios
    (nombre_usuario, correo, hash_contrasena, nombre_completo, rol)
VALUES
    ('admin', 'admin@rtp.gob.mx',
     '$2y$10$3ww2fG4ikD8skCa8nTSRpONHJV4ohidPbmCmPLIRzV2jhhJ2EXYgS',
     'Administrador RTP', 'administrador');

	 SELECT id_usuario, nombre_usuario, correo, rol, activo, creado_en
FROM gestion_usuarios;

SELECT * FROM gestion_miembros_proyecto;

-- Agregar campo de último acceso a usuarios
ALTER TABLE gestion_usuarios
    ADD COLUMN IF NOT EXISTS ultimo_acceso TIMESTAMP;

-- Agregar umbral configurable de días sin acceso (para alertas)
ALTER TABLE gestion_usuarios
    ADD COLUMN IF NOT EXISTS umbral_alerta_dias INTEGER DEFAULT 15;

-- Índice para ordenar por último acceso
CREATE INDEX IF NOT EXISTS idx_gestion_usuarios_ultimo_acceso
    ON gestion_usuarios(ultimo_acceso);




	-- ============================================================
-- ARCHIVADO (soft-delete: se puede restaurar)
-- ============================================================
ALTER TABLE gestion_proyectos
    ADD COLUMN IF NOT EXISTS archivado BOOLEAN DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS archivado_en TIMESTAMP,
    ADD COLUMN IF NOT EXISTS archivado_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL;

ALTER TABLE gestion_actividades
    ADD COLUMN IF NOT EXISTS archivada BOOLEAN DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS archivada_en TIMESTAMP,
    ADD COLUMN IF NOT EXISTS archivada_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL;

CREATE INDEX IF NOT EXISTS idx_gestion_proyectos_archivado ON gestion_proyectos(archivado);
CREATE INDEX IF NOT EXISTS idx_gestion_actividades_archivada ON gestion_actividades(archivada);

-- ============================================================
-- ELIMINACIÓN (hard-delete: se borra de la BD)
-- ============================================================
ALTER TABLE gestion_proyectos
    ADD COLUMN IF NOT EXISTS eliminado BOOLEAN DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS eliminado_en TIMESTAMP,
    ADD COLUMN IF NOT EXISTS eliminado_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL;

ALTER TABLE gestion_actividades
    ADD COLUMN IF NOT EXISTS eliminada BOOLEAN DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS eliminada_en TIMESTAMP,
    ADD COLUMN IF NOT EXISTS eliminada_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL;

CREATE INDEX IF NOT EXISTS idx_gestion_proyectos_eliminado ON gestion_proyectos(eliminado);
CREATE INDEX IF NOT EXISTS idx_gestion_actividades_eliminada ON gestion_actividades(eliminada);

-- ============================================================
-- USUARIOS: finalizar actividades y eliminación
-- ============================================================
ALTER TABLE gestion_usuarios
    ADD COLUMN IF NOT EXISTS actividades_finalizadas BOOLEAN DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS actividades_finalizadas_en TIMESTAMP,
    ADD COLUMN IF NOT EXISTS eliminado BOOLEAN DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS eliminado_en TIMESTAMP;

CREATE INDEX IF NOT EXISTS idx_gestion_usuarios_eliminado ON gestion_usuarios(eliminado);

-- ============================================================
-- REASIGNACIONES PENDIENTES (para cuando se elimina un usuario)
-- ============================================================
CREATE TABLE IF NOT EXISTS gestion_reasignaciones_pendientes (
    id_reasignacion SERIAL PRIMARY KEY,
    id_actividad INTEGER NOT NULL REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    id_usuario_anterior INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    id_usuario_nuevo INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    motivo TEXT,
    completada BOOLEAN DEFAULT FALSE,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    completado_en TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_reasignaciones_pendientes ON gestion_reasignaciones_pendientes(completada);

-- ============================================================
-- NOTIFICACIONES: campos para acciones
-- ============================================================
ALTER TABLE gestion_notificaciones
    ADD COLUMN IF NOT EXISTS requiere_accion BOOLEAN DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS accion_completada BOOLEAN DEFAULT FALSE,
    ADD COLUMN IF NOT EXISTS actividad_pendiente_id INTEGER REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    ADD COLUMN IF NOT EXISTS usuario_a_eliminar_id INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL;







	-- Ejecuta esto UNA VEZ
ALTER TABLE gestion_proyectos ADD COLUMN IF NOT EXISTS archivado BOOLEAN DEFAULT FALSE;
ALTER TABLE gestion_proyectos ADD COLUMN IF NOT EXISTS archivado_en TIMESTAMP;
ALTER TABLE gestion_proyectos ADD COLUMN IF NOT EXISTS archivado_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL;
ALTER TABLE gestion_proyectos ADD COLUMN IF NOT EXISTS eliminado BOOLEAN DEFAULT FALSE;
ALTER TABLE gestion_proyectos ADD COLUMN IF NOT EXISTS eliminado_en TIMESTAMP;
ALTER TABLE gestion_proyectos ADD COLUMN IF NOT EXISTS eliminado_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL;

ALTER TABLE gestion_actividades ADD COLUMN IF NOT EXISTS archivada BOOLEAN DEFAULT FALSE;
ALTER TABLE gestion_actividades ADD COLUMN IF NOT EXISTS archivada_en TIMESTAMP;
ALTER TABLE gestion_actividades ADD COLUMN IF NOT EXISTS archivada_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL;
ALTER TABLE gestion_actividades ADD COLUMN IF NOT EXISTS eliminada BOOLEAN DEFAULT FALSE;
ALTER TABLE gestion_actividades ADD COLUMN IF NOT EXISTS eliminada_en TIMESTAMP;
ALTER TABLE gestion_actividades ADD COLUMN IF NOT EXISTS eliminada_por INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL;

ALTER TABLE gestion_usuarios ADD COLUMN IF NOT EXISTS actividades_finalizadas BOOLEAN DEFAULT FALSE;
ALTER TABLE gestion_usuarios ADD COLUMN IF NOT EXISTS actividades_finalizadas_en TIMESTAMP;
ALTER TABLE gestion_usuarios ADD COLUMN IF NOT EXISTS eliminado BOOLEAN DEFAULT FALSE;
ALTER TABLE gestion_usuarios ADD COLUMN IF NOT EXISTS eliminado_en TIMESTAMP;

CREATE TABLE IF NOT EXISTS gestion_reasignaciones_pendientes (
    id_reasignacion SERIAL PRIMARY KEY,
    id_actividad INTEGER NOT NULL REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    id_usuario_anterior INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    id_usuario_nuevo INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    motivo TEXT,
    completada BOOLEAN DEFAULT FALSE,
    creado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    completado_en TIMESTAMP
);

ALTER TABLE gestion_notificaciones ADD COLUMN IF NOT EXISTS requiere_accion BOOLEAN DEFAULT FALSE;
ALTER TABLE gestion_notificaciones ADD COLUMN IF NOT EXISTS accion_completada BOOLEAN DEFAULT FALSE;
ALTER TABLE gestion_notificaciones ADD COLUMN IF NOT EXISTS actividad_pendiente_id INTEGER REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE;
ALTER TABLE gestion_notificaciones ADD COLUMN IF NOT EXISTS usuario_a_eliminar_id INTEGER REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL;



SELECT column_name
FROM information_schema.columns
WHERE table_name = 'gestion_proyectos'
ORDER BY ordinal_position;


SELECT column_name FROM information_schema.columns
WHERE table_name = 'gestion_actividades'
ORDER BY ordinal_position;


SELECT column_name FROM information_schema.columns
WHERE table_name = 'gestion_usuarios'
ORDER BY ordinal_position;







-- Ver qué usuarios eliminados siguen como miembros
SELECT m.id_miembro, u.nombre_completo, u.eliminado, m.id_proyecto
FROM gestion_miembros_proyecto m
JOIN gestion_usuarios u ON u.id_usuario = m.id_usuario
WHERE u.eliminado = TRUE;





DELETE FROM gestion_miembros_proyecto
WHERE id_usuario IN (
    SELECT id_usuario FROM gestion_usuarios WHERE eliminado = TRUE
);





SELECT id_usuario, nombre_usuario, correo, rol, activo, eliminado
FROM gestion_usuarios
ORDER BY id_usuario DESC
LIMIT 5;








-- ============================================================
-- LIMPIAR USUARIOS ELIMINADOS ACTUALES
-- ============================================================

-- 1. Reasignar actividades del usuario 2 al admin (id=1)
UPDATE gestion_actividades
SET asignado_a = 1
WHERE asignado_a IN (2, 3);

-- 2. Quitar al usuario 2 y 3 de todos los proyectos
DELETE FROM gestion_miembros_proyecto WHERE id_usuario IN (2, 3);

-- 3. Borrar comentarios
DELETE FROM gestion_comentarios_actividad WHERE id_usuario IN (2, 3);

-- 4. Borrar notificaciones
DELETE FROM gestion_notificaciones WHERE id_usuario IN (2, 3);

-- 5. Borrar eventos de calendario
DELETE FROM gestion_eventos_calendario WHERE id_usuario IN (2, 3);

-- 6. Borrar adjuntos subidos por ellos
UPDATE gestion_adjuntos_actividad SET subido_por = 1 WHERE subido_por IN (2, 3);

-- 7. Cambiar autor de historial
UPDATE gestion_historial_actividad SET id_usuario = 1 WHERE id_usuario IN (2, 3);
UPDATE gestion_historial_bloqueos_actividad SET realizado_por = 1 WHERE realizado_por IN (2, 3);
UPDATE gestion_historial_estado_proyecto SET id_usuario = 1 WHERE id_usuario IN (2, 3);

-- 8. Invitaciones creadas por ellos
UPDATE gestion_invitaciones SET creado_por = 1 WHERE creado_por IN (2, 3);

-- 9. Proyectos de los que eran responsables
UPDATE gestion_proyectos SET id_responsable = 1 WHERE id_responsable IN (2, 3);

-- 10. Proyectos que crearon
UPDATE gestion_proyectos SET creado_por = 1 WHERE creado_por IN (2, 3);

-- 11. Actividades que crearon
UPDATE gestion_actividades SET creado_por = 1 WHERE creado_por IN (2, 3);

-- 12. Bloqueos que hicieron
UPDATE gestion_actividades SET bloqueado_por = 1 WHERE bloqueado_por IN (2, 3);
UPDATE gestion_actividades SET desbloqueado_por = 1 WHERE desbloqueado_por IN (2, 3);
UPDATE gestion_actividades SET enviada_revision_por = 1 WHERE enviada_revision_por IN (2, 3);
UPDATE gestion_actividades SET aprobada_por = 1 WHERE aprobada_por IN (2, 3);
UPDATE gestion_actividades SET archivada_por = 1 WHERE archivada_por IN (2, 3);
UPDATE gestion_actividades SET eliminada_por = 1 WHERE eliminada_por IN (2, 3);

-- 13. Archivos y proyectos archivados por ellos
UPDATE gestion_proyectos SET archivado_por = 1 WHERE archivado_por IN (2, 3);
UPDATE gestion_proyectos SET eliminado_por = 1 WHERE eliminado_por IN (2, 3);

-- 14. FINALMENTE: borrar los usuarios
DELETE FROM gestion_usuarios WHERE id_usuario IN (2, 3);





SELECT id_usuario, nombre_usuario, correo
FROM gestion_usuarios
ORDER BY id_usuario;








-- Reasignar actividades al admin
UPDATE gestion_actividades SET asignado_a = 1 WHERE asignado_a IN (2, 3);

-- Quitar de proyectos
DELETE FROM gestion_miembros_proyecto WHERE id_usuario IN (2, 3);

-- Borrar comentarios
DELETE FROM gestion_comentarios_actividad WHERE id_usuario IN (2, 3);

-- Borrar notificaciones
DELETE FROM gestion_notificaciones WHERE id_usuario IN (2, 3);

-- Borrar eventos
DELETE FROM gestion_eventos_calendario WHERE id_usuario IN (2, 3);

-- Reasignar resto de referencias
UPDATE gestion_adjuntos_actividad SET subido_por = 1 WHERE subido_por IN (2, 3);
UPDATE gestion_historial_actividad SET id_usuario = 1 WHERE id_usuario IN (2, 3);
UPDATE gestion_historial_bloqueos_actividad SET realizado_por = 1 WHERE realizado_por IN (2, 3);
UPDATE gestion_historial_estado_proyecto SET id_usuario = 1 WHERE id_usuario IN (2, 3);
UPDATE gestion_invitaciones SET creado_por = 1 WHERE creado_por IN (2, 3);
UPDATE gestion_proyectos SET id_responsable = 1 WHERE id_responsable IN (2, 3);
UPDATE gestion_proyectos SET creado_por = 1 WHERE creado_por IN (2, 3);
UPDATE gestion_actividades SET creado_por = 1 WHERE creado_por IN (2, 3);
UPDATE gestion_actividades SET bloqueado_por = 1 WHERE bloqueado_por IN (2, 3);
UPDATE gestion_actividades SET desbloqueado_por = 1 WHERE desbloqueado_por IN (2, 3);
UPDATE gestion_actividades SET enviada_revision_por = 1 WHERE enviada_revision_por IN (2, 3);
UPDATE gestion_actividades SET aprobada_por = 1 WHERE aprobada_por IN (2, 3);
UPDATE gestion_actividades SET archivada_por = 1 WHERE archivada_por IN (2, 3);
UPDATE gestion_actividades SET eliminada_por = 1 WHERE eliminada_por IN (2, 3);
UPDATE gestion_proyectos SET archivado_por = 1 WHERE archivado_por IN (2, 3);
UPDATE gestion_proyectos SET eliminado_por = 1 WHERE eliminado_por IN (2, 3);

-- BORRAR LOS USUARIOS
DELETE FROM gestion_usuarios WHERE id_usuario IN (2, 3);








-- ============================================================
-- AGREGAR CAMPO DE PORCENTAJE DE APORTE A ACTIVIDADES
-- ============================================================
ALTER TABLE gestion_actividades
    ADD COLUMN IF NOT EXISTS porcentaje_aporte NUMERIC(5,2) DEFAULT 0;

CREATE INDEX IF NOT EXISTS idx_gestion_actividades_porcentaje
    ON gestion_actividades(porcentaje_aporte);




	SELECT column_name, data_type
FROM information_schema.columns
WHERE table_name = 'gestion_actividades'
ORDER BY ordinal_position;









-- ============================================================
-- TABLA DE MÚLTIPLES RESPONSABLES POR ACTIVIDAD
-- ============================================================
CREATE TABLE IF NOT EXISTS gestion_actividades_responsables (
    id_asignacion SERIAL PRIMARY KEY,
    id_actividad INTEGER NOT NULL REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    id_usuario INTEGER NOT NULL REFERENCES gestion_usuarios(id_usuario) ON DELETE CASCADE,
    asignado_en TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE (id_actividad, id_usuario)
);

CREATE INDEX IF NOT EXISTS idx_act_resp_actividad
    ON gestion_actividades_responsables(id_actividad);
CREATE INDEX IF NOT EXISTS idx_act_resp_usuario
    ON gestion_actividades_responsables(id_usuario);








	INSERT INTO gestion_actividades_responsables (id_actividad, id_usuario)
SELECT id_actividad, asignado_a
FROM gestion_actividades
WHERE asignado_a IS NOT NULL
ON CONFLICT (id_actividad, id_usuario) DO NOTHING;





SELECT
    ar.id_asignacion,
    a.titulo AS actividad,
    u.nombre_completo AS responsable
FROM gestion_actividades_responsables ar
JOIN gestion_actividades a ON a.id_actividad = ar.id_actividad
JOIN gestion_usuarios u ON u.id_usuario = ar.id_usuario
ORDER BY ar.id_asignacion;










-- ============================================================
-- AGREGAR CAMPO PARA GUARDAR ESTADO ANTERIOR AL BLOQUEO
-- ============================================================
ALTER TABLE gestion_actividades
    ADD COLUMN IF NOT EXISTS estado_antes_bloqueo VARCHAR(20);









	ALTER TABLE gestion_invitaciones
ADD COLUMN id_actividad INT NULL DEFAULT NULL;






ALTER TABLE gestion_invitaciones
ADD CONSTRAINT fk_invitaciones_actividad
FOREIGN KEY (id_actividad)
REFERENCES gestion_actividades(id_actividad)
ON DELETE CASCADE;




SELECT data_type
FROM information_schema.columns
WHERE table_name = 'gestion_actividades'
  AND column_name = 'id_actividad';






  SELECT column_name, data_type, is_nullable
FROM information_schema.columns
WHERE table_name = 'gestion_proyectos'
ORDER BY ordinal_position;




ALTER TABLE gestion_proyectos
ADD COLUMN bloqueado BOOLEAN NOT NULL DEFAULT FALSE;



ALTER TABLE gestion_proyectos
ADD COLUMN motivo_bloqueo TEXT NULL;


ALTER TABLE gestion_proyectos
ADD COLUMN bloqueado_en TIMESTAMP NULL;




ALTER TABLE gestion_proyectos
ADD COLUMN bloqueado_por INT NULL;






ALTER TABLE gestion_proyectos
ADD CONSTRAINT fk_proyectos_bloqueado_por
FOREIGN KEY (bloqueado_por)
REFERENCES gestion_usuarios(id_usuario)
ON DELETE SET NULL;







CREATE TABLE gestion_historial_proyecto (
    id_historial     SERIAL PRIMARY KEY,
    id_proyecto      INT NOT NULL,
    id_usuario       INT NULL,
    tipo             VARCHAR(30) NOT NULL,
    accion           VARCHAR(50) NOT NULL,
    descripcion      TEXT NOT NULL,
    metadata         JSONB NULL,
    creado_en        TIMESTAMP NOT NULL DEFAULT NOW(),
    CONSTRAINT fk_hist_proyecto
        FOREIGN KEY (id_proyecto)
        REFERENCES gestion_proyectos(id_proyecto)
        ON DELETE CASCADE,
    CONSTRAINT fk_hist_usuario
        FOREIGN KEY (id_usuario)
        REFERENCES gestion_usuarios(id_usuario)
        ON DELETE SET NULL
);






CREATE INDEX idx_hist_proyecto
ON gestion_historial_proyecto(id_proyecto, creado_en DESC);






CREATE INDEX idx_hist_tipo
ON gestion_historial_proyecto(tipo);






SELECT column_name, data_type, is_nullable
FROM information_schema.columns
WHERE table_name = 'gestion_proyectos'
ORDER BY ordinal_position;






SELECT column_name, data_type, is_nullable
FROM information_schema.columns
WHERE table_name = 'gestion_historial_proyecto'
ORDER BY ordinal_position;





ALTER TABLE gestion_proyectos
ADD COLUMN fecha_apertura TIMESTAMP NULL;




ALTER TABLE gestion_proyectos
ADD COLUMN abierto BOOLEAN NOT NULL DEFAULT TRUE;






SELECT column_name, data_type, is_nullable
FROM information_schema.columns
WHERE table_name = 'gestion_proyectos'
  AND column_name IN ('fecha_apertura', 'abierto')
ORDER BY ordinal_position;






SELECT column_name, data_type, is_nullable
FROM information_schema.columns
WHERE table_name = 'gestion_proyectos'
  AND column_name IN ('fecha_inicio', 'fecha_fin');






  ALTER TABLE gestion_proyectos 
  ADD COLUMN orden_manual INTEGER DEFAULT 0,
  ADD COLUMN columna_manual VARCHAR(30) DEFAULT NULL;





  SELECT id_proyecto, nombre, columna_manual, orden_manual 
FROM gestion_proyectos 
WHERE id_proyecto = 4;





SELECT 
    table_name AS "Tabla",
    column_name AS "Columna",
    data_type AS "Tipo",
    character_maximum_length AS "Longitud",
    is_nullable AS "Nulo",
    column_default AS "Default"
FROM information_schema.columns
WHERE table_schema = 'public'
ORDER BY table_name, ordinal_position;





SELECT id_proyecto, nombre, columna_manual, orden_manual, porcentaje_avance
FROM gestion_proyectos
WHERE id_proyecto = 4;







ALTER TABLE gestion_actividades ADD COLUMN fecha_inicio DATE NULL;








SELECT
    table_name,
    column_name,
    data_type,
    character_maximum_length,
    is_nullable,
    column_default
FROM information_schema.columns
WHERE table_schema = 'public'
ORDER BY table_name, ordinal_position;






SELECT id_proyecto, nombre, estado, columna_manual, porcentaje_avance
FROM gestion_proyectos
WHERE columna_manual = 'finalizado'
   OR estado = 'finalizado';









   UPDATE gestion_proyectos
SET estado = CASE columna_manual
    WHEN 'finalizado'  THEN 'finalizado'
    WHEN 'en_revision' THEN 'en_riesgo'
    WHEN 'en_curso'    THEN 'activo'
    WHEN 'sin_iniciar' THEN 'activo'
    ELSE estado
END
WHERE columna_manual IS NOT NULL
  AND estado IS DISTINCT FROM CASE columna_manual
    WHEN 'finalizado'  THEN 'finalizado'
    WHEN 'en_revision' THEN 'en_riesgo'
    WHEN 'en_curso'    THEN 'activo'
    WHEN 'sin_iniciar' THEN 'activo'
    ELSE estado
END;




SELECT id_proyecto, nombre, estado, columna_manual
FROM gestion_proyectos
WHERE id_proyecto IN (3)
   OR columna_manual IS NOT NULL
ORDER BY id_proyecto;





SELECT id_proyecto, nombre, estado, columna_manual, bloqueado
FROM gestion_proyectos
WHERE id_proyecto = 1;





SELECT column_name, data_type, is_nullable, column_default 
FROM information_schema.columns 
WHERE table_name = 'gestion_proyectos';





SELECT 
    table_name,
    column_name,
    data_type,
    character_maximum_length,
    is_nullable,
    column_default
FROM information_schema.columns
WHERE table_schema = 'public'
ORDER BY table_name, ordinal_position;






SELECT 
    conname AS nombre_restriccion, 
    pg_get_constraintdef(oid) AS definicion
FROM pg_constraint
WHERE conrelid = 'gestion_actividades'::regclass 
  AND contype = 'c';






  ALTER TABLE gestion_actividades DROP CONSTRAINT gestion_actividades_estado_check;
ALTER TABLE gestion_actividades ADD CONSTRAINT gestion_actividades_estado_check CHECK (estado IN ('por_hacer', 'en_curso', 'en_revision', 'completada', 'bloqueado', 'programado'));





SELECT 
    conname AS nombre_restriccion,
    pg_get_constraintdef(oid) AS definicion
FROM pg_constraint
WHERE conrelid = 'gestion_actividades'::regclass 
  AND contype = 'c'
  AND conname = 'gestion_actividades_estado_check';





  SELECT 
    table_name, 
    column_name, 
    data_type, 
    is_nullable, 
    column_default
FROM 
    information_schema.columns
WHERE 
    table_schema = 'public' 
    AND table_name IN ('gestion_proyectos', 'gestion_actividades', 'gestion_usuarios')
ORDER BY 
    table_name, ordinal_position;







	SELECT table_name, column_name
FROM information_schema.columns
WHERE table_schema = 'public'
  AND table_name IN ('gestion_proyectos','gestion_actividades')
  AND column_name IN ('actualizado_en','creado_en','modificado_en','updated_at')
ORDER BY table_name, column_name;





SELECT
  p.id_proyecto,
  p.nombre,
  p.prioridad,
  p.porcentaje_avance,
  COALESCE(
    (SELECT MAX(a.actualizado_en) FROM gestion_actividades a
      WHERE a.id_proyecto = p.id_proyecto AND a.archivada = FALSE AND a.eliminada = FALSE),
    (SELECT MAX(a.creado_en) FROM gestion_actividades a
      WHERE a.id_proyecto = p.id_proyecto AND a.archivada = FALSE AND a.eliminada = FALSE),
    p.actualizado_en,
    p.creado_en
  ) AS ultima_actividad,
  EXTRACT(DAY FROM (NOW() - COALESCE(
    (SELECT MAX(a.actualizado_en) FROM gestion_actividades a
      WHERE a.id_proyecto = p.id_proyecto AND a.archivada = FALSE AND a.eliminada = FALSE),
    (SELECT MAX(a.creado_en) FROM gestion_actividades a
      WHERE a.id_proyecto = p.id_proyecto AND a.archivada = FALSE AND a.eliminada = FALSE),
    p.actualizado_en,
    p.creado_en
  )))::int AS dias_sin_cambios
FROM gestion_proyectos p
WHERE p.archivado = FALSE
  AND p.eliminado = FALSE
  AND p.estado <> 'finalizado'
  AND COALESCE(
    (SELECT MAX(a.actualizado_en) FROM gestion_actividades a
      WHERE a.id_proyecto = p.id_proyecto AND a.archivada = FALSE AND a.eliminada = FALSE),
    (SELECT MAX(a.creado_en) FROM gestion_actividades a
      WHERE a.id_proyecto = p.id_proyecto AND a.archivada = FALSE AND a.eliminada = FALSE),
    p.actualizado_en,
    p.creado_en
  ) < NOW() - INTERVAL '7 days'
ORDER BY ultima_actividad ASC;   -- los más viejos primero = más días sin cambios




SELECT NOW() AS ahora_servidor, CURRENT_DATE AS hoy;





SELECT
  p.id_proyecto,
  p.nombre,
  p.prioridad,
  p.porcentaje_avance,
  COALESCE(
    (SELECT MAX(a.actualizado_en) FROM gestion_actividades a
      WHERE a.id_proyecto = p.id_proyecto AND a.archivada = FALSE AND a.eliminada = FALSE),
    (SELECT MAX(a.creado_en) FROM gestion_actividades a
      WHERE a.id_proyecto = p.id_proyecto AND a.archivada = FALSE AND a.eliminada = FALSE),
    p.actualizado_en,
    p.creado_en
  ) AS ultima_actividad,
  GREATEST(0, EXTRACT(DAY FROM (NOW() - COALESCE(
    (SELECT MAX(a.actualizado_en) FROM gestion_actividades a
      WHERE a.id_proyecto = p.id_proyecto AND a.archivada = FALSE AND a.eliminada = FALSE),
    (SELECT MAX(a.creado_en) FROM gestion_actividades a
      WHERE a.id_proyecto = p.id_proyecto AND a.archivada = FALSE AND a.eliminada = FALSE),
    p.actualizado_en,
    p.creado_en
  )))::int) AS dias_sin_cambios
FROM gestion_proyectos p
WHERE p.archivado = FALSE
  AND p.eliminado = FALSE
  AND p.estado <> 'finalizado'
  AND (p.columna_manual IS NULL OR p.columna_manual <> 'finalizado')
  AND (p.porcentaje_avance IS NULL OR p.porcentaje_avance < 100)
  AND COALESCE(
    (SELECT MAX(a.actualizado_en) FROM gestion_actividades a
      WHERE a.id_proyecto = p.id_proyecto AND a.archivada = FALSE AND a.eliminada = FALSE),
    (SELECT MAX(a.creado_en) FROM gestion_actividades a
      WHERE a.id_proyecto = p.id_proyecto AND a.archivada = FALSE AND a.eliminada = FALSE),
    p.actualizado_en,
    p.creado_en
  ) < NOW() - INTERVAL '7 days'
ORDER BY ultima_actividad ASC;




SELECT id_proyecto, nombre, estado, columna_manual, porcentaje_avance
FROM gestion_proyectos p
WHERE p.archivado = FALSE
  AND p.eliminado = FALSE
  AND p.estado NOT IN ('finalizado','cancelado')
  AND (p.columna_manual IS NULL OR p.columna_manual <> 'finalizado')
  AND (p.porcentaje_avance IS NULL OR p.porcentaje_avance < 100);







-- ============================================================
-- SCRIPT DE PRUEBA: PROYECTOS EN DIFERENTES TRIMESTRES (2026)
-- ============================================================

DO $$
DECLARE
    v_admin_id INT;
    v_proj_t1 INT;
    v_proj_t2 INT;
    v_proj_t4 INT;
BEGIN
    -- 1. Obtener el ID de tu usuario administrador
    SELECT id_usuario INTO v_admin_id FROM gestion_usuarios WHERE rol = 'administrador' LIMIT 1;
    
    IF v_admin_id IS NULL THEN
        RAISE EXCEPTION 'No se encontró un usuario administrador.';
    END IF;

    -- ========================================================
    -- PROYECTO 1 (Trimestre 1: Enero - Marzo 2026)
    -- Este proyecto estará 100% finalizado.
    -- ========================================================
    INSERT INTO gestion_proyectos (
        nombre, descripcion, estado, prioridad, porcentaje_avance, 
        fecha_inicio, fecha_fin, creado_en, actualizado_en, 
        ultima_actividad_en, id_responsable, columna_manual
    ) VALUES (
        'Prueba T1 · Campaña Enero', 'Proyecto de prueba creado en T1', 'activo', 'alta', 100, 
        '2026-01-10', '2026-03-20', '2026-01-15 10:00:00', '2026-03-20 18:00:00', 
        '2026-03-20 18:00:00', v_admin_id, 'finalizado'
    ) RETURNING id_proyecto INTO v_proj_t1;

    -- Actividad T1 (Completada)
    INSERT INTO gestion_actividades (
        id_proyecto, titulo, estado, prioridad, fecha_limite, 
        asignado_a, creado_en, actualizado_en
    ) VALUES (
        v_proj_t1, 'Diseño de arte T1', 'completada', 'alta', '2026-02-15',
        v_admin_id, '2026-01-16 10:00:00', '2026-02-10 15:00:00'
    );

    -- ========================================================
    -- PROYECTO 2 (Trimestre 2: Abril - Junio 2026)
    -- Este proyecto estará En Curso (con actividades vencidas y por vencer)
    -- ========================================================
    INSERT INTO gestion_proyectos (
        nombre, descripcion, estado, prioridad, porcentaje_avance, 
        fecha_inicio, fecha_fin, creado_en, actualizado_en, 
        ultima_actividad_en, id_responsable
    ) VALUES (
        'Prueba T2 · Desarrollo Web', 'Proyecto de prueba creado en T2', 'activo', 'media', 45, 
        '2026-04-01', '2026-06-30', '2026-04-05 09:00:00', '2026-05-15 12:00:00', 
        '2026-05-15 12:00:00', v_admin_id
    ) RETURNING id_proyecto INTO v_proj_t2;

    -- Actividad T2.1 (En curso, vence pronto)
    INSERT INTO gestion_actividades (
        id_proyecto, titulo, estado, prioridad, fecha_limite, 
        asignado_a, creado_en, actualizado_en
    ) VALUES (
        v_proj_t2, 'Maquetación Home', 'en_curso', 'alta', '2026-06-10',
        v_admin_id, '2026-04-10 10:00:00', '2026-05-15 12:00:00'
    );
    
    -- Actividad T2.2 (Por hacer, vencida)
    INSERT INTO gestion_actividades (
        id_proyecto, titulo, estado, prioridad, fecha_limite, 
        asignado_a, creado_en, actualizado_en
    ) VALUES (
        v_proj_t2, 'Integración Base de Datos', 'por_hacer', 'media', '2026-05-30',
        v_admin_id, '2026-04-12 10:00:00', '2026-05-01 10:00:00'
    );

    -- ========================================================
    -- PROYECTO 3 (Trimestre 4: Octubre - Diciembre 2026)
    -- Este proyecto estará DETENIDO (> 7 días sin cambios desde el 9 de Nov)
    -- ========================================================
    INSERT INTO gestion_proyectos (
        nombre, descripcion, estado, prioridad, porcentaje_avance, 
        fecha_inicio, fecha_fin, creado_en, actualizado_en, 
        ultima_actividad_en, id_responsable
    ) VALUES (
        'Prueba T4 · Lanzamiento Invierno', 'Proyecto de prueba detenido', 'activo', 'baja', 10, 
        '2026-10-01', '2026-12-31', '2026-10-05 08:00:00', '2026-10-20 10:00:00', 
        '2026-10-20 10:00:00', v_admin_id
    ) RETURNING id_proyecto INTO v_proj_t4;

    -- Actividad T4 (Bloqueada para probar el semáforo rojo)
    INSERT INTO gestion_actividades (
        id_proyecto, titulo, estado, prioridad, fecha_limite, 
        asignado_a, creado_en, actualizado_en
    ) VALUES (
        v_proj_t4, 'Campaña Redes Sociales', 'bloqueado', 'alta', '2026-11-15',
        v_admin_id, '2026-10-06 10:00:00', '2026-10-20 10:00:00'
    );

    -- IMPORTANTE: Enlazar al administrador como miembro de estos proyectos
    INSERT INTO gestion_miembros_proyecto (id_proyecto, id_usuario) VALUES 
    (v_proj_t1, v_admin_id),
    (v_proj_t2, v_admin_id),
    (v_proj_t4, v_admin_id);

END $$;







DO $$
DECLARE
    v_admin_id INT;
BEGIN
    SELECT id_usuario INTO v_admin_id FROM gestion_usuarios WHERE rol = 'administrador' LIMIT 1;

    -- Buscamos los 3 proyectos por su nombre y los enlazamos
    INSERT INTO gestion_miembros_proyecto (id_proyecto, id_usuario, rol_miembro) 
    SELECT id_proyecto, v_admin_id, 'administrador' 
    FROM gestion_proyectos 
    WHERE nombre IN ('Prueba T1 · Campaña Enero', 'Prueba T2 · Desarrollo Web', 'Prueba T4 · Lanzamiento Invierno');
END $$;






-- 1. Insertar Proyectos
INSERT INTO gestion_proyectos (nombre, estado, prioridad, porcentaje_avance, fecha_inicio, fecha_fin, creado_en, actualizado_en, ultima_actividad_en, id_responsable, columna_manual)
VALUES 
('Prueba T1 · Campaña Enero', 'activo', 'alta', 100, '2026-01-10', '2026-03-20', '2026-01-15 10:00:00', '2026-03-20 18:00:00', '2026-03-20 18:00:00', 1, 'finalizado'),
('Prueba T2 · Desarrollo Web', 'activo', 'media', 45, '2026-04-01', '2026-06-30', '2026-04-05 09:00:00', '2026-05-15 12:00:00', '2026-05-15 12:00:00', 1, NULL),
('Prueba T4 · Lanzamiento Invierno', 'activo', 'baja', 10, '2026-10-01', '2026-12-31', '2026-10-05 08:00:00', '2026-10-20 10:00:00', '2026-10-20 10:00:00', 1, NULL);

-- 2. Insertar Actividades (usando subconsultas para encontrar el ID del proyecto que acabamos de crear)
INSERT INTO gestion_actividades (id_proyecto, titulo, estado, prioridad, fecha_limite, asignado_a, creado_en, actualizado_en)
SELECT id_proyecto, 'Diseño de arte T1', 'completada', 'alta', '2026-02-15', 1, '2026-01-16 10:00:00', '2026-02-10 15:00:00' FROM gestion_proyectos WHERE nombre = 'Prueba T1 · Campaña Enero';

INSERT INTO gestion_actividades (id_proyecto, titulo, estado, prioridad, fecha_limite, asignado_a, creado_en, actualizado_en)
SELECT id_proyecto, 'Maquetación Home', 'en_curso', 'alta', '2026-06-10', 1, '2026-04-10 10:00:00', '2026-05-15 12:00:00' FROM gestion_proyectos WHERE nombre = 'Prueba T2 · Desarrollo Web';

INSERT INTO gestion_actividades (id_proyecto, titulo, estado, prioridad, fecha_limite, asignado_a, creado_en, actualizado_en)
SELECT id_proyecto, 'Integración BD', 'por_hacer', 'media', '2026-05-30', 1, '2026-04-12 10:00:00', '2026-05-01 10:00:00' FROM gestion_proyectos WHERE nombre = 'Prueba T2 · Desarrollo Web';

INSERT INTO gestion_actividades (id_proyecto, titulo, estado, prioridad, fecha_limite, asignado_a, creado_en, actualizado_en)
SELECT id_proyecto, 'Campaña Redes', 'bloqueado', 'alta', '2026-11-15', 1, '2026-10-06 10:00:00', '2026-10-20 10:00:00' FROM gestion_proyectos WHERE nombre = 'Prueba T4 · Lanzamiento Invierno';










SELECT column_name, data_type, is_nullable
FROM information_schema.columns
WHERE table_name = 'gestion_notificaciones'
ORDER BY ordinal_position;



SELECT id_notificacion, id_usuario, tipo, titulo, mensaje, leida, creado_en 
FROM gestion_notificaciones 
WHERE tipo = 'bloqueo' 
ORDER BY id_notificacion DESC LIMIT 5;





SELECT id_notificacion, id_usuario, tipo, titulo, mensaje, leida, creado_en 
FROM gestion_notificaciones 
WHERE tipo = 'recordatorio' 
ORDER BY id_notificacion DESC LIMIT 5;





SELECT id_proyecto, nombre, columna_manual, bloqueado, fecha_apertura
FROM gestion_proyectos
WHERE LOWER(nombre) LIKE '%rtp kanban%';



UPDATE gestion_proyectos
SET columna_manual = NULL
WHERE columna_manual IN ('en_revision', 'en_curso', 'sin_iniciar');







SELECT
    c.table_name,
    c.ordinal_position,
    c.column_name,
    c.data_type,
    c.character_maximum_length,
    c.is_nullable,
    c.column_default
FROM information_schema.columns c
WHERE c.table_schema = 'public'
  AND c.table_name IN (
    'gestion_proyectos',
    'gestion_actividades',
    'gestion_actividades_responsables',
    'gestion_historial_proyecto',
    'gestion_notificaciones',
    'gestion_usuarios',
    'gestion_miembros_proyecto'
  )
ORDER BY c.table_name, c.ordinal_position;




ALTER TABLE gestion_proyectos
  ADD COLUMN columna_fijada_manualmente BOOLEAN NOT NULL DEFAULT FALSE,
  ADD COLUMN fijada_por_usuario_id     INTEGER NULL,
  ADD COLUMN fijada_en                 TIMESTAMP WITHOUT TIME ZONE NULL;





  SELECT
    conname AS nombre_restriccion,
    pg_get_constraintdef(oid) AS definicion
FROM pg_constraint
WHERE conrelid = 'public.gestion_usuarios'::regclass
  AND contype = 'c';




  ALTER TABLE public.gestion_usuarios
DROP CONSTRAINT gestion_usuarios_rol_check;

ALTER TABLE public.gestion_usuarios
ADD CONSTRAINT gestion_usuarios_rol_check
CHECK (
    rol IN (
        'superadmin',
        'administrador',
        'responsable',
        'visualizador'
    )
);




SELECT
    id_usuario,
    nombre_completo,
    nombre_usuario,
    correo,
    rol,
    activo,
    eliminado
FROM public.gestion_usuarios
ORDER BY id_usuario;




UPDATE public.gestion_usuarios
SET rol = 'superadmin',
    actualizado_en = CURRENT_TIMESTAMP
WHERE id_usuario = 1;



UPDATE public.gestion_usuarios
SET rol = 'administrador',
    actualizado_en = CURRENT_TIMESTAMP
WHERE id_usuario = 4
  AND activo = TRUE
  AND eliminado = FALSE;





  SELECT
    id_usuario,
    nombre_usuario,
    correo,
    rol,
    activo,
    eliminado
FROM gestion_usuarios
ORDER BY id_usuario;





SELECT
    column_name,
    data_type
FROM information_schema.columns
WHERE table_name = 'gestion_usuarios'
ORDER BY ordinal_position;





SELECT id_proyecto, nombre, bloqueado, columna_manual, columna_fijada_manualmente 
FROM gestion_proyectos 
WHERE columna_manual = 'bloqueado' OR bloqueado = TRUE;




