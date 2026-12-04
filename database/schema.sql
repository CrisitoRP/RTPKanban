-- ============================================================
-- RTP_KANBAN - Script de recreación COMPLETO de la base
-- PostgreSQL 17.11 / esquema public
-- Incluye: secuencias, tablas, columnas, tipos, defaults,
--          PK, FK, UNIQUE, CHECK, índices, vistas,
--          funciones y triggers.
-- Ejecutar en base VACÍA. Atómico (BEGIN/COMMIT).
-- ============================================================

BEGIN;

-- ------------------------------------------------------------
-- 1. SECUENCIAS
-- ------------------------------------------------------------
CREATE SEQUENCE IF NOT EXISTS gestion_usuarios_id_usuario_seq;
CREATE SEQUENCE IF NOT EXISTS gestion_proyectos_id_proyecto_seq;
CREATE SEQUENCE IF NOT EXISTS gestion_actividades_id_actividad_seq;
CREATE SEQUENCE IF NOT EXISTS gestion_actividades_responsables_id_asignacion_seq;
CREATE SEQUENCE IF NOT EXISTS gestion_adjuntos_actividad_id_adjunto_seq;
CREATE SEQUENCE IF NOT EXISTS gestion_comentarios_actividad_id_comentario_seq;
CREATE SEQUENCE IF NOT EXISTS gestion_eventos_calendario_id_evento_seq;
CREATE SEQUENCE IF NOT EXISTS gestion_historial_actividad_id_historial_seq;
CREATE SEQUENCE IF NOT EXISTS gestion_historial_bloqueos_actividad_id_bloqueo_seq;
CREATE SEQUENCE IF NOT EXISTS gestion_historial_estado_proyecto_id_historial_seq;
CREATE SEQUENCE IF NOT EXISTS gestion_historial_proyecto_id_historial_seq;
CREATE SEQUENCE IF NOT EXISTS gestion_instantaneas_avance_id_instantanea_seq;
CREATE SEQUENCE IF NOT EXISTS gestion_invitaciones_id_invitacion_seq;
CREATE SEQUENCE IF NOT EXISTS gestion_miembros_proyecto_id_miembro_seq;
CREATE SEQUENCE IF NOT EXISTS gestion_notificaciones_id_notificacion_seq;
CREATE SEQUENCE IF NOT EXISTS gestion_reasignaciones_pendientes_id_reasignacion_seq;

-- ------------------------------------------------------------
-- 2. TABLAS
-- ------------------------------------------------------------

CREATE TABLE gestion_usuarios (
    id_usuario                  integer NOT NULL DEFAULT nextval('gestion_usuarios_id_usuario_seq'::regclass),
    nombre_usuario              character varying(80)  NOT NULL,
    correo                      character varying(150) NOT NULL,
    hash_contrasena             character varying(255) NOT NULL,
    nombre_completo             character varying(150) NOT NULL,
    rol                         character varying(20)  NOT NULL DEFAULT 'visualizador'::character varying,
    activo                      boolean DEFAULT true,
    url_avatar                  character varying(255),
    creado_en                   timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    actualizado_en              timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    ultimo_acceso               timestamp without time zone,
    umbral_alerta_dias          integer DEFAULT 15,
    actividades_finalizadas     boolean DEFAULT false,
    actividades_finalizadas_en  timestamp without time zone,
    eliminado                   boolean DEFAULT false,
    eliminado_en                timestamp without time zone,
    CONSTRAINT gestion_usuarios_pkey PRIMARY KEY (id_usuario),
    CONSTRAINT gestion_usuarios_correo_key UNIQUE (correo),
    CONSTRAINT gestion_usuarios_nombre_usuario_key UNIQUE (nombre_usuario),
    CONSTRAINT gestion_usuarios_rol_check CHECK (
        (rol)::text = ANY (ARRAY['superadmin','administrador','responsable','visualizador']::text[])
    )
);
ALTER SEQUENCE gestion_usuarios_id_usuario_seq OWNED BY gestion_usuarios.id_usuario;

CREATE TABLE gestion_proyectos (
    id_proyecto                  integer NOT NULL DEFAULT nextval('gestion_proyectos_id_proyecto_seq'::regclass),
    nombre                       character varying(200) NOT NULL,
    descripcion                  text,
    fecha_inicio                 date,
    fecha_fin                    date,
    estado                       character varying(20) DEFAULT 'activo'::character varying,
    prioridad                    character varying(20) DEFAULT 'media'::character varying,
    id_responsable               integer,
    creado_por                   integer,
    porcentaje_avance            numeric(5,2) DEFAULT 0,
    ultima_actividad_en          timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    creado_en                    timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    actualizado_en               timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    archivado                    boolean DEFAULT false,
    archivado_en                 timestamp without time zone,
    archivado_por                integer,
    eliminado                    boolean DEFAULT false,
    eliminado_en                 timestamp without time zone,
    eliminado_por                integer,
    bloqueado                    boolean NOT NULL DEFAULT false,
    motivo_bloqueo               text,
    bloqueado_en                 timestamp without time zone,
    bloqueado_por                integer,
    fecha_apertura               timestamp without time zone,
    abierto                      boolean NOT NULL DEFAULT true,
    orden_manual                 integer DEFAULT 0,
    columna_manual               character varying(30) DEFAULT NULL::character varying,
    columna_fijada_manualmente   boolean NOT NULL DEFAULT false,
    fijada_por_usuario_id        integer,
    fijada_en                    timestamp without time zone,
    CONSTRAINT gestion_proyectos_pkey PRIMARY KEY (id_proyecto),
    CONSTRAINT gestion_proyectos_estado_check CHECK (
        (estado)::text = ANY (ARRAY['activo','en_riesgo','en_revision','detenido','finalizado','cancelado']::text[])
    ),
    CONSTRAINT gestion_proyectos_prioridad_check CHECK (
        (prioridad)::text = ANY (ARRAY['baja','media','alta','critica']::text[])
    ),
    CONSTRAINT gestion_proyectos_archivado_por_fkey FOREIGN KEY (archivado_por) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    CONSTRAINT gestion_proyectos_bloqueado_por_fkey FOREIGN KEY (bloqueado_por) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    CONSTRAINT gestion_proyectos_creado_por_fkey FOREIGN KEY (creado_por) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    CONSTRAINT gestion_proyectos_eliminado_por_fkey FOREIGN KEY (eliminado_por) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    CONSTRAINT gestion_proyectos_id_responsable_fkey FOREIGN KEY (id_responsable) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL
);
ALTER SEQUENCE gestion_proyectos_id_proyecto_seq OWNED BY gestion_proyectos.id_proyecto;

CREATE TABLE gestion_actividades (
    id_actividad            integer NOT NULL DEFAULT nextval('gestion_actividades_id_actividad_seq'::regclass),
    id_proyecto             integer NOT NULL,
    titulo                  character varying(200) NOT NULL,
    descripcion             text,
    estado                  character varying(20) DEFAULT 'por_hacer'::character varying,
    prioridad               character varying(20) DEFAULT 'media'::character varying,
    asignado_a              integer,
    fecha_limite            date,
    posicion                integer DEFAULT 0,
    bloqueado_en            timestamp without time zone,
    bloqueado_por           integer,
    motivo_bloqueo          text,
    desbloqueado_en         timestamp without time zone,
    desbloqueado_por        integer,
    enviada_revision_en     timestamp without time zone,
    enviada_revision_por    integer,
    aprobada_en             timestamp without time zone,
    aprobada_por            integer,
    creado_por              integer,
    creado_en               timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    actualizado_en          timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    archivada               boolean DEFAULT false,
    archivada_en            timestamp without time zone,
    archivada_por           integer,
    eliminada               boolean DEFAULT false,
    eliminada_en            timestamp without time zone,
    eliminada_por           integer,
    porcentaje_aporte       numeric(5,2) DEFAULT 0,
    estado_antes_bloqueo    character varying(20),
    fecha_inicio            date,
    CONSTRAINT gestion_actividades_pkey PRIMARY KEY (id_actividad),
    CONSTRAINT gestion_actividades_estado_check CHECK (
        (estado)::text = ANY (ARRAY['por_hacer','en_curso','en_revision','completada','bloqueado','programado']::text[])
    ),
    CONSTRAINT gestion_actividades_prioridad_check CHECK (
        (prioridad)::text = ANY (ARRAY['baja','media','alta','critica']::text[])
    ),
    CONSTRAINT gestion_actividades_aprobada_por_fkey FOREIGN KEY (aprobada_por) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    CONSTRAINT gestion_actividades_archivada_por_fkey FOREIGN KEY (archivada_por) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    CONSTRAINT gestion_actividades_asignado_a_fkey FOREIGN KEY (asignado_a) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    CONSTRAINT gestion_actividades_bloqueado_por_fkey FOREIGN KEY (bloqueado_por) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    CONSTRAINT gestion_actividades_creado_por_fkey FOREIGN KEY (creado_por) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    CONSTRAINT gestion_actividades_desbloqueado_por_fkey FOREIGN KEY (desbloqueado_por) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    CONSTRAINT gestion_actividades_eliminada_por_fkey FOREIGN KEY (eliminada_por) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    CONSTRAINT gestion_actividades_enviada_revision_por_fkey FOREIGN KEY (enviada_revision_por) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    CONSTRAINT gestion_actividades_id_proyecto_fkey FOREIGN KEY (id_proyecto) REFERENCES gestion_proyectos(id_proyecto) ON DELETE CASCADE
);
ALTER SEQUENCE gestion_actividades_id_actividad_seq OWNED BY gestion_actividades.id_actividad;

CREATE TABLE gestion_actividades_responsables (
    id_asignacion   integer NOT NULL DEFAULT nextval('gestion_actividades_responsables_id_asignacion_seq'::regclass),
    id_actividad    integer NOT NULL,
    id_usuario      integer NOT NULL,
    asignado_en     timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT gestion_actividades_responsables_pkey PRIMARY KEY (id_asignacion),
    CONSTRAINT gestion_actividades_responsables_id_actividad_id_usuario_key UNIQUE (id_actividad, id_usuario),
    CONSTRAINT gestion_actividades_responsables_id_actividad_fkey FOREIGN KEY (id_actividad) REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    CONSTRAINT gestion_actividades_responsables_id_usuario_fkey FOREIGN KEY (id_usuario) REFERENCES gestion_usuarios(id_usuario) ON DELETE CASCADE
);
ALTER SEQUENCE gestion_actividades_responsables_id_asignacion_seq OWNED BY gestion_actividades_responsables.id_asignacion;

CREATE TABLE gestion_adjuntos_actividad (
    id_adjunto      integer NOT NULL DEFAULT nextval('gestion_adjuntos_actividad_id_adjunto_seq'::regclass),
    id_actividad    integer NOT NULL,
    tipo            character varying(20) NOT NULL,
    nombre_archivo  character varying(255),
    ruta_archivo    character varying(500),
    url_externa     character varying(1000),
    tipo_mime       character varying(100),
    tamano_archivo  integer,
    subido_por      integer,
    subido_en       timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT gestion_adjuntos_actividad_pkey PRIMARY KEY (id_adjunto),
    CONSTRAINT gestion_adjuntos_actividad_tipo_check CHECK (
        (tipo)::text = ANY (ARRAY['archivo','imagen','enlace']::text[])
    ),
    CONSTRAINT gestion_adjuntos_actividad_id_actividad_fkey FOREIGN KEY (id_actividad) REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    CONSTRAINT gestion_adjuntos_actividad_subido_por_fkey FOREIGN KEY (subido_por) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL
);
ALTER SEQUENCE gestion_adjuntos_actividad_id_adjunto_seq OWNED BY gestion_adjuntos_actividad.id_adjunto;

CREATE TABLE gestion_comentarios_actividad (
    id_comentario   integer NOT NULL DEFAULT nextval('gestion_comentarios_actividad_id_comentario_seq'::regclass),
    id_actividad    integer NOT NULL,
    id_usuario      integer NOT NULL,
    contenido       text NOT NULL,
    es_nota_admin   boolean DEFAULT false,
    creado_en       timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT gestion_comentarios_actividad_pkey PRIMARY KEY (id_comentario),
    CONSTRAINT gestion_comentarios_actividad_id_actividad_fkey FOREIGN KEY (id_actividad) REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    CONSTRAINT gestion_comentarios_actividad_id_usuario_fkey FOREIGN KEY (id_usuario) REFERENCES gestion_usuarios(id_usuario) ON DELETE CASCADE
);
ALTER SEQUENCE gestion_comentarios_actividad_id_comentario_seq OWNED BY gestion_comentarios_actividad.id_comentario;

CREATE TABLE gestion_eventos_calendario (
    id_evento      integer NOT NULL DEFAULT nextval('gestion_eventos_calendario_id_evento_seq'::regclass),
    id_usuario     integer NOT NULL,
    id_proyecto    integer,
    id_actividad   integer,
    titulo         character varying(200) NOT NULL,
    descripcion    text,
    fecha_evento   date NOT NULL,
    color          character varying(20) DEFAULT '#3788d8'::character varying,
    tipo_evento    character varying(20) DEFAULT 'personalizado'::character varying,
    creado_en      timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT gestion_eventos_calendario_pkey PRIMARY KEY (id_evento),
    CONSTRAINT gestion_eventos_calendario_tipo_evento_check CHECK (
        (tipo_evento)::text = ANY (ARRAY['proyecto','actividad','personalizado']::text[])
    ),
    CONSTRAINT gestion_eventos_calendario_id_actividad_fkey FOREIGN KEY (id_actividad) REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    CONSTRAINT gestion_eventos_calendario_id_proyecto_fkey FOREIGN KEY (id_proyecto) REFERENCES gestion_proyectos(id_proyecto) ON DELETE CASCADE,
    CONSTRAINT gestion_eventos_calendario_id_usuario_fkey FOREIGN KEY (id_usuario) REFERENCES gestion_usuarios(id_usuario) ON DELETE CASCADE
);
ALTER SEQUENCE gestion_eventos_calendario_id_evento_seq OWNED BY gestion_eventos_calendario.id_evento;

CREATE TABLE gestion_historial_actividad (
    id_historial    integer NOT NULL DEFAULT nextval('gestion_historial_actividad_id_historial_seq'::regclass),
    id_actividad    integer NOT NULL,
    id_usuario      integer,
    accion          character varying(100) NOT NULL,
    valor_anterior  text,
    valor_nuevo     text,
    creado_en       timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT gestion_historial_actividad_pkey PRIMARY KEY (id_historial),
    CONSTRAINT gestion_historial_actividad_id_actividad_fkey FOREIGN KEY (id_actividad) REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    CONSTRAINT gestion_historial_actividad_id_usuario_fkey FOREIGN KEY (id_usuario) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL
);
ALTER SEQUENCE gestion_historial_actividad_id_historial_seq OWNED BY gestion_historial_actividad.id_historial;

CREATE TABLE gestion_historial_bloqueos_actividad (
    id_bloqueo              integer NOT NULL DEFAULT nextval('gestion_historial_bloqueos_actividad_id_bloqueo_seq'::regclass),
    id_actividad            integer NOT NULL,
    accion                  character varying(20) NOT NULL,
    motivo                  text,
    fecha_limite_anterior   date,
    fecha_limite_nueva      date,
    realizado_por           integer,
    creado_en               timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT gestion_historial_bloqueos_actividad_pkey PRIMARY KEY (id_bloqueo),
    CONSTRAINT gestion_historial_bloqueos_actividad_accion_check CHECK (
        (accion)::text = ANY (ARRAY['bloqueo','desbloqueo']::text[])
    ),
    CONSTRAINT gestion_historial_bloqueos_actividad_id_actividad_fkey FOREIGN KEY (id_actividad) REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    CONSTRAINT gestion_historial_bloqueos_actividad_realizado_por_fkey FOREIGN KEY (realizado_por) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL
);
ALTER SEQUENCE gestion_historial_bloqueos_actividad_id_bloqueo_seq OWNED BY gestion_historial_bloqueos_actividad.id_bloqueo;

CREATE TABLE gestion_historial_estado_proyecto (
    id_historial      integer NOT NULL DEFAULT nextval('gestion_historial_estado_proyecto_id_historial_seq'::regclass),
    id_proyecto       integer NOT NULL,
    id_usuario        integer,
    estado_anterior   character varying(20),
    estado_nuevo      character varying(20),
    avance_anterior   numeric(5,2),
    avance_nuevo      numeric(5,2),
    comentario        text,
    creado_en         timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT gestion_historial_estado_proyecto_pkey PRIMARY KEY (id_historial),
    CONSTRAINT gestion_historial_estado_proyecto_id_proyecto_fkey FOREIGN KEY (id_proyecto) REFERENCES gestion_proyectos(id_proyecto) ON DELETE CASCADE,
    CONSTRAINT gestion_historial_estado_proyecto_id_usuario_fkey FOREIGN KEY (id_usuario) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL
);
ALTER SEQUENCE gestion_historial_estado_proyecto_id_historial_seq OWNED BY gestion_historial_estado_proyecto.id_historial;

CREATE TABLE gestion_historial_proyecto (
    id_historial   integer NOT NULL DEFAULT nextval('gestion_historial_proyecto_id_historial_seq'::regclass),
    id_proyecto    integer NOT NULL,
    id_usuario     integer,
    tipo           character varying(30) NOT NULL,
    accion         character varying(50) NOT NULL,
    descripcion    text NOT NULL,
    metadata       jsonb,
    creado_en      timestamp without time zone NOT NULL DEFAULT now(),
    CONSTRAINT gestion_historial_proyecto_pkey PRIMARY KEY (id_historial),
    CONSTRAINT fk_hist_proyecto FOREIGN KEY (id_proyecto) REFERENCES gestion_proyectos(id_proyecto) ON DELETE CASCADE,
    CONSTRAINT fk_hist_usuario FOREIGN KEY (id_usuario) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL
);
ALTER SEQUENCE gestion_historial_proyecto_id_historial_seq OWNED BY gestion_historial_proyecto.id_historial;

CREATE TABLE gestion_instantaneas_avance (
    id_instantanea      integer NOT NULL DEFAULT nextval('gestion_instantaneas_avance_id_instantanea_seq'::regclass),
    id_proyecto         integer NOT NULL,
    porcentaje_avance   numeric(5,2) NOT NULL,
    fecha               date DEFAULT CURRENT_DATE,
    CONSTRAINT gestion_instantaneas_avance_pkey PRIMARY KEY (id_instantanea),
    CONSTRAINT gestion_instantaneas_avance_id_proyecto_fecha_key UNIQUE (id_proyecto, fecha),
    CONSTRAINT gestion_instantaneas_avance_id_proyecto_fkey FOREIGN KEY (id_proyecto) REFERENCES gestion_proyectos(id_proyecto) ON DELETE CASCADE
);
ALTER SEQUENCE gestion_instantaneas_avance_id_instantanea_seq OWNED BY gestion_instantaneas_avance.id_instantanea;

CREATE TABLE gestion_invitaciones (
    id_invitacion   integer NOT NULL DEFAULT nextval('gestion_invitaciones_id_invitacion_seq'::regclass),
    id_proyecto     integer NOT NULL,
    correo          character varying(150) NOT NULL,
    rol_miembro     character varying(20) NOT NULL,
    token           character varying(255) NOT NULL,
    estado          character varying(20) DEFAULT 'pendiente'::character varying,
    expira_en       timestamp without time zone NOT NULL,
    creado_por      integer,
    creado_en       timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    aceptado_en     timestamp without time zone,
    id_actividad    integer,
    CONSTRAINT gestion_invitaciones_pkey PRIMARY KEY (id_invitacion),
    CONSTRAINT gestion_invitaciones_token_key UNIQUE (token),
    CONSTRAINT gestion_invitaciones_estado_check CHECK (
        (estado)::text = ANY (ARRAY['pendiente','aceptada','rechazada','expirada']::text[])
    ),
    CONSTRAINT gestion_invitaciones_rol_miembro_check CHECK (
        (rol_miembro)::text = ANY (ARRAY['administrador','responsable','visualizador']::text[])
    ),
    CONSTRAINT fk_invitaciones_actividad FOREIGN KEY (id_actividad) REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    CONSTRAINT gestion_invitaciones_creado_por_fkey FOREIGN KEY (creado_por) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    CONSTRAINT gestion_invitaciones_id_proyecto_fkey FOREIGN KEY (id_proyecto) REFERENCES gestion_proyectos(id_proyecto) ON DELETE CASCADE
);
ALTER SEQUENCE gestion_invitaciones_id_invitacion_seq OWNED BY gestion_invitaciones.id_invitacion;

CREATE TABLE gestion_miembros_proyecto (
    id_miembro    integer NOT NULL DEFAULT nextval('gestion_miembros_proyecto_id_miembro_seq'::regclass),
    id_proyecto   integer NOT NULL,
    id_usuario    integer NOT NULL,
    rol_miembro   character varying(20) NOT NULL,
    se_unio_en    timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT gestion_miembros_proyecto_pkey PRIMARY KEY (id_miembro),
    CONSTRAINT gestion_miembros_proyecto_id_proyecto_id_usuario_key UNIQUE (id_proyecto, id_usuario),
    CONSTRAINT gestion_miembros_proyecto_rol_miembro_check CHECK (
        (rol_miembro)::text = ANY (ARRAY['administrador','responsable','visualizador']::text[])
    ),
    CONSTRAINT gestion_miembros_proyecto_id_proyecto_fkey FOREIGN KEY (id_proyecto) REFERENCES gestion_proyectos(id_proyecto) ON DELETE CASCADE,
    CONSTRAINT gestion_miembros_proyecto_id_usuario_fkey FOREIGN KEY (id_usuario) REFERENCES gestion_usuarios(id_usuario) ON DELETE CASCADE
);
ALTER SEQUENCE gestion_miembros_proyecto_id_miembro_seq OWNED BY gestion_miembros_proyecto.id_miembro;

CREATE TABLE gestion_notificaciones (
    id_notificacion         integer NOT NULL DEFAULT nextval('gestion_notificaciones_id_notificacion_seq'::regclass),
    id_usuario              integer NOT NULL,
    id_proyecto             integer,
    id_actividad            integer,
    tipo                    character varying(40) NOT NULL,
    titulo                  character varying(200) NOT NULL,
    mensaje                 text NOT NULL,
    leida                   boolean DEFAULT false,
    creado_en               timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    requiere_accion         boolean DEFAULT false,
    accion_completada       boolean DEFAULT false,
    actividad_pendiente_id  integer,
    usuario_a_eliminar_id   integer,
    CONSTRAINT gestion_notificaciones_pkey PRIMARY KEY (id_notificacion),
    CONSTRAINT gestion_notificaciones_actividad_pendiente_id_fkey FOREIGN KEY (actividad_pendiente_id) REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    CONSTRAINT gestion_notificaciones_id_actividad_fkey FOREIGN KEY (id_actividad) REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    CONSTRAINT gestion_notificaciones_id_proyecto_fkey FOREIGN KEY (id_proyecto) REFERENCES gestion_proyectos(id_proyecto) ON DELETE CASCADE,
    CONSTRAINT gestion_notificaciones_id_usuario_fkey FOREIGN KEY (id_usuario) REFERENCES gestion_usuarios(id_usuario) ON DELETE CASCADE,
    CONSTRAINT gestion_notificaciones_usuario_a_eliminar_id_fkey FOREIGN KEY (usuario_a_eliminar_id) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL
);
ALTER SEQUENCE gestion_notificaciones_id_notificacion_seq OWNED BY gestion_notificaciones.id_notificacion;

CREATE TABLE gestion_reasignaciones_pendientes (
    id_reasignacion      integer NOT NULL DEFAULT nextval('gestion_reasignaciones_pendientes_id_reasignacion_seq'::regclass),
    id_actividad         integer NOT NULL,
    id_usuario_anterior  integer,
    id_usuario_nuevo     integer,
    motivo               text,
    completada           boolean DEFAULT false,
    creado_en            timestamp without time zone DEFAULT CURRENT_TIMESTAMP,
    completado_en        timestamp without time zone,
    CONSTRAINT gestion_reasignaciones_pendientes_pkey PRIMARY KEY (id_reasignacion),
    CONSTRAINT gestion_reasignaciones_pendientes_id_actividad_fkey FOREIGN KEY (id_actividad) REFERENCES gestion_actividades(id_actividad) ON DELETE CASCADE,
    CONSTRAINT gestion_reasignaciones_pendientes_id_usuario_anterior_fkey FOREIGN KEY (id_usuario_anterior) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL,
    CONSTRAINT gestion_reasignaciones_pendientes_id_usuario_nuevo_fkey FOREIGN KEY (id_usuario_nuevo) REFERENCES gestion_usuarios(id_usuario) ON DELETE SET NULL
);
ALTER SEQUENCE gestion_reasignaciones_pendientes_id_reasignacion_seq OWNED BY gestion_reasignaciones_pendientes.id_reasignacion;

-- ------------------------------------------------------------
-- 3. ÍNDICES NO-CONSTRAINT
-- ------------------------------------------------------------
CREATE INDEX idx_gestion_actividades_archivada    ON gestion_actividades (archivada);
CREATE INDEX idx_gestion_actividades_asignado     ON gestion_actividades (asignado_a);
CREATE INDEX idx_gestion_actividades_eliminada    ON gestion_actividades (eliminada);
CREATE INDEX idx_gestion_actividades_estado       ON gestion_actividades (estado);
CREATE INDEX idx_gestion_actividades_porcentaje   ON gestion_actividades (porcentaje_aporte);
CREATE INDEX idx_gestion_actividades_proyecto     ON gestion_actividades (id_proyecto);
CREATE INDEX idx_act_resp_actividad               ON gestion_actividades_responsables (id_actividad);
CREATE INDEX idx_act_resp_usuario                 ON gestion_actividades_responsables (id_usuario);
CREATE INDEX idx_gestion_adjuntos_actividad       ON gestion_adjuntos_actividad (id_actividad);
CREATE INDEX idx_gestion_comentarios_actividad    ON gestion_comentarios_actividad (id_actividad);
CREATE INDEX idx_gestion_eventos_fecha            ON gestion_eventos_calendario (fecha_evento);
CREATE INDEX idx_gestion_eventos_usuario          ON gestion_eventos_calendario (id_usuario);
CREATE INDEX idx_gestion_historial_actividad      ON gestion_historial_actividad (id_actividad);
CREATE INDEX idx_gestion_hist_bloqueos_actividad  ON gestion_historial_bloqueos_actividad (id_actividad);
CREATE INDEX idx_gestion_hist_proyecto            ON gestion_historial_estado_proyecto (id_proyecto);
CREATE INDEX idx_hist_proyecto                    ON gestion_historial_proyecto (id_proyecto, creado_en DESC);
CREATE INDEX idx_hist_tipo                        ON gestion_historial_proyecto (tipo);
CREATE INDEX idx_gestion_instantaneas_proyecto    ON gestion_instantaneas_avance (id_proyecto);
CREATE INDEX idx_gestion_invitaciones_correo      ON gestion_invitaciones (correo);
CREATE INDEX idx_gestion_invitaciones_token       ON gestion_invitaciones (token);
CREATE INDEX idx_gestion_miembros_proyecto        ON gestion_miembros_proyecto (id_proyecto);
CREATE INDEX idx_gestion_miembros_usuario         ON gestion_miembros_proyecto (id_usuario);
CREATE INDEX idx_gestion_notificaciones_leida     ON gestion_notificaciones (leida);
CREATE INDEX idx_gestion_notificaciones_usuario   ON gestion_notificaciones (id_usuario);
CREATE INDEX idx_gestion_proyectos_archivado      ON gestion_proyectos (archivado);
CREATE INDEX idx_gestion_proyectos_eliminado      ON gestion_proyectos (eliminado);
CREATE INDEX idx_gestion_proyectos_estado         ON gestion_proyectos (estado);
CREATE INDEX idx_gestion_proyectos_responsable    ON gestion_proyectos (id_responsable);
CREATE INDEX idx_reasignaciones_pendientes        ON gestion_reasignaciones_pendientes (completada);
CREATE INDEX idx_gestion_usuarios_correo          ON gestion_usuarios (correo);
CREATE INDEX idx_gestion_usuarios_eliminado       ON gestion_usuarios (eliminado);
CREATE INDEX idx_gestion_usuarios_rol             ON gestion_usuarios (rol);
CREATE INDEX idx_gestion_usuarios_ultimo_acceso   ON gestion_usuarios (ultimo_acceso);

-- ------------------------------------------------------------
-- 4. VISTAS
-- ------------------------------------------------------------
CREATE OR REPLACE VIEW vista_proyectos_detenidos AS
SELECT id_proyecto,
       nombre,
       descripcion,
       fecha_inicio,
       fecha_fin,
       estado,
       prioridad,
       id_responsable,
       creado_por,
       porcentaje_avance,
       ultima_actividad_en,
       creado_en,
       actualizado_en
FROM gestion_proyectos
WHERE (estado)::text = ANY (ARRAY['activo'::character varying,'en_riesgo'::character varying]::text[])
  AND ultima_actividad_en < (now() - '7 days'::interval);

CREATE OR REPLACE VIEW vista_resumen_actividades AS
SELECT id_proyecto,
       estado,
       count(*) AS total
FROM gestion_actividades
GROUP BY id_proyecto, estado;

CREATE OR REPLACE VIEW vista_resumen_proyectos AS
SELECT estado,
       count(*) AS total,
       round(avg(porcentaje_avance), 2) AS avance_promedio
FROM gestion_proyectos
GROUP BY estado;

-- ------------------------------------------------------------
-- 5. FUNCIONES
-- ------------------------------------------------------------
CREATE OR REPLACE FUNCTION public.calcular_avance_proyecto(p_id_proyecto integer)
RETURNS numeric
LANGUAGE plpgsql
AS $function$
DECLARE
    suma NUMERIC := 0;
BEGIN
    SELECT COALESCE(SUM(
        (COALESCE(porcentaje_aporte, 0) / 100.0) *
        CASE estado
            WHEN 'por_hacer'   THEN 0.0
            WHEN 'en_curso'    THEN 0.5
            WHEN 'en_revision' THEN 0.5
            WHEN 'completada'  THEN 1.0
            WHEN 'programado'  THEN 0.0
            WHEN 'bloqueado'   THEN 0.0
            ELSE 0.0
        END
    ), 0) * 100.0 INTO suma
    FROM gestion_actividades
    WHERE id_proyecto = p_id_proyecto
      AND archivada = FALSE
      AND eliminada = FALSE;

    RETURN LEAST(100, GREATEST(0, ROUND(suma, 2)));
END;
$function$;

CREATE OR REPLACE FUNCTION public.fn_actualizar_avance_proyecto()
RETURNS trigger
LANGUAGE plpgsql
AS $function$
BEGIN
    UPDATE gestion_proyectos
    SET porcentaje_avance = calcular_avance_proyecto(COALESCE(NEW.id_proyecto, OLD.id_proyecto)),
        ultima_actividad_en = CURRENT_TIMESTAMP,
        actualizado_en = CURRENT_TIMESTAMP
    WHERE id_proyecto = COALESCE(NEW.id_proyecto, OLD.id_proyecto);
    RETURN NEW;
END;
$function$;

CREATE OR REPLACE FUNCTION public.fn_historial_actividad()
RETURNS trigger
LANGUAGE plpgsql
AS $function$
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
$function$;

CREATE OR REPLACE FUNCTION public.fn_historial_proyecto()
RETURNS trigger
LANGUAGE plpgsql
AS $function$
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
$function$;

-- ------------------------------------------------------------
-- 6. TRIGGERS
-- ------------------------------------------------------------
CREATE TRIGGER trg_actividad_avance
AFTER INSERT OR UPDATE OR DELETE ON gestion_actividades
FOR EACH ROW EXECUTE FUNCTION fn_actualizar_avance_proyecto();

CREATE TRIGGER trg_historial_actividad
AFTER UPDATE ON gestion_actividades
FOR EACH ROW EXECUTE FUNCTION fn_historial_actividad();

CREATE TRIGGER trg_historial_proyecto
AFTER UPDATE ON gestion_proyectos
FOR EACH ROW EXECUTE FUNCTION fn_historial_proyecto();

COMMIT;