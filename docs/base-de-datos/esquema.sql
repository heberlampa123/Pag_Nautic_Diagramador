-- Esquema de NAUTIC en PostgreSQL 18, generado con pg_dump. Referencia: la base se crea con las migraciones de backend/database/migrations.

CREATE EXTENSION IF NOT EXISTS btree_gist WITH SCHEMA public;

COMMENT ON EXTENSION btree_gist IS 'support for indexing common datatypes in GiST';

CREATE FUNCTION public.fn_ip_en_subred() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
  IF NEW.direccion IS NOT NULL AND NOT EXISTS (SELECT 1 FROM subredes s WHERE s.id = NEW.subred_id AND NEW.direccion << s.red) THEN
    RAISE EXCEPTION 'La IP % no pertenece a la subred indicada (RN-08)', NEW.direccion USING ERRCODE = 'check_violation';
  END IF;
  SELECT s.dominio_direccionamiento_id INTO NEW.dominio_direccionamiento_id FROM subredes s WHERE s.id = NEW.subred_id;
  RETURN NEW;
END; $$;

CREATE FUNCTION public.fn_rango_en_subred() RETURNS trigger
    LANGUAGE plpgsql
    AS $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM subredes s WHERE s.id = NEW.subred_id AND NEW.ip_inicio << s.red AND NEW.ip_fin << s.red) THEN
    RAISE EXCEPTION 'El rango DHCP % - % no pertenece a la subred indicada', NEW.ip_inicio, NEW.ip_fin USING ERRCODE = 'check_violation';
  END IF;
  RETURN NEW;
END; $$;

CREATE TABLE public.adjuntos (
    id bigint NOT NULL,
    adjuntable_tipo character varying(100) NOT NULL,
    adjuntable_id bigint NOT NULL,
    ruta character varying(255) NOT NULL,
    nombre_original character varying(255) NOT NULL,
    tipo_mime character varying(100) NOT NULL,
    tamano_bytes bigint NOT NULL,
    subido_por bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT adjuntos_tamano CHECK ((tamano_bytes <= 5242880))
);

CREATE SEQUENCE public.adjuntos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.adjuntos_id_seq OWNED BY public.adjuntos.id;

CREATE TABLE public.ambientes (
    id bigint NOT NULL,
    piso_id bigint NOT NULL,
    tipo_ambiente_id bigint NOT NULL,
    unidad_organizacional_id bigint,
    nombre character varying(150) NOT NULL,
    codigo character varying(30),
    es_area_comun boolean DEFAULT false NOT NULL,
    es_tecnico_principal boolean DEFAULT false NOT NULL,
    plano_x bigint,
    plano_y bigint,
    plano_ancho bigint,
    plano_alto bigint,
    dado_de_baja_en timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.ambientes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.ambientes_id_seq OWNED BY public.ambientes.id;

CREATE TABLE public.asignaciones_ip (
    id bigint NOT NULL,
    interfaz_id bigint,
    subred_id bigint NOT NULL,
    dominio_direccionamiento_id bigint NOT NULL,
    direccion inet,
    modo character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    motivo character varying(150),
    CONSTRAINT asignaciones_ip_direccion_segun_modo CHECK (((((modo)::text = 'dinamica'::text) AND (direccion IS NULL)) OR (((modo)::text <> 'dinamica'::text) AND (direccion IS NOT NULL)))),
    CONSTRAINT asignaciones_ip_modo_check CHECK (((modo)::text = ANY ((ARRAY['estatica'::character varying, 'reservada'::character varying, 'dinamica'::character varying])::text[]))),
    CONSTRAINT asignaciones_ip_reserva_con_motivo CHECK ((((interfaz_id IS NULL) = (motivo IS NOT NULL)) AND ((interfaz_id IS NOT NULL) OR ((modo)::text = 'reservada'::text))))
);

CREATE SEQUENCE public.asignaciones_ip_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.asignaciones_ip_id_seq OWNED BY public.asignaciones_ip.id;

CREATE TABLE public.asignaciones_rol (
    id bigint NOT NULL,
    usuario_id bigint NOT NULL,
    rol_id bigint NOT NULL,
    ambito_tipo character varying(255) NOT NULL,
    ambito_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT asignaciones_rol_ambito_coherente CHECK ((((ambito_tipo)::text = 'institucion'::text) = (ambito_id IS NULL))),
    CONSTRAINT asignaciones_rol_ambito_tipo_check CHECK (((ambito_tipo)::text = ANY ((ARRAY['institucion'::character varying, 'sede'::character varying, 'edificio'::character varying, 'piso'::character varying, 'ambiente'::character varying])::text[])))
);

CREATE SEQUENCE public.asignaciones_rol_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.asignaciones_rol_id_seq OWNED BY public.asignaciones_rol.id;

CREATE TABLE public.asociaciones_inalambricas (
    id bigint NOT NULL,
    dispositivo_id bigint NOT NULL,
    red_inalambrica_id bigint NOT NULL,
    interfaz_id bigint NOT NULL,
    conectado_por bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.asociaciones_inalambricas_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.asociaciones_inalambricas_id_seq OWNED BY public.asociaciones_inalambricas.id;

CREATE TABLE public.auditorias (
    id bigint NOT NULL,
    usuario_id bigint,
    evento character varying(50) NOT NULL,
    auditable_tipo character varying(100),
    auditable_id bigint,
    valores_anteriores jsonb,
    valores_nuevos jsonb,
    direccion_ip inet,
    agente_usuario text,
    created_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);

CREATE SEQUENCE public.auditorias_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.auditorias_id_seq OWNED BY public.auditorias.id;

CREATE TABLE public.cache (
    key character varying(255) NOT NULL,
    value text NOT NULL,
    expiration bigint NOT NULL
);

CREATE TABLE public.cache_locks (
    key character varying(255) NOT NULL,
    owner character varying(255) NOT NULL,
    expiration bigint NOT NULL
);

CREATE TABLE public.categorias_cable (
    id bigint NOT NULL,
    tipo_cable_id bigint NOT NULL,
    nombre character varying(50) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.categorias_cable_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.categorias_cable_id_seq OWNED BY public.categorias_cable.id;

CREATE TABLE public.categorias_dispositivo (
    id bigint NOT NULL,
    nombre character varying(100) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.categorias_dispositivo_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.categorias_dispositivo_id_seq OWNED BY public.categorias_dispositivo.id;

CREATE TABLE public.concesiones_dhcp (
    id bigint NOT NULL,
    dispositivo_id bigint NOT NULL,
    servidor_id bigint NOT NULL,
    direccion character varying(45) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.concesiones_dhcp_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.concesiones_dhcp_id_seq OWNED BY public.concesiones_dhcp.id;

CREATE TABLE public.conexiones (
    id bigint NOT NULL,
    tipo_cable_id bigint NOT NULL,
    categoria_cable_id bigint,
    tramo character varying(255),
    etiqueta character varying(50),
    longitud_m numeric(8,2),
    es_cruzado boolean,
    inicio_en timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    fin_en timestamp(0) without time zone,
    motivo_fin text,
    creado_por bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    color character(7),
    CONSTRAINT conexiones_tramo_check CHECK (((tramo)::text = ANY ((ARRAY['horizontal'::character varying, 'troncal'::character varying, 'parcheo'::character varying])::text[])))
);

CREATE SEQUENCE public.conexiones_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.conexiones_id_seq OWNED BY public.conexiones.id;

CREATE TABLE public.configuraciones_router (
    id bigint NOT NULL,
    dispositivo_id bigint NOT NULL,
    interfaz_wan_id bigint,
    ip_lan character varying(45) NOT NULL,
    prefijo_lan smallint NOT NULL,
    dhcp_activo boolean DEFAULT true NOT NULL,
    dhcp_inicio character varying(45),
    dhcp_fin character varying(45),
    dns character varying(45),
    salida_internet boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    red_ipv6 character varying(45)
);

CREATE SEQUENCE public.configuraciones_router_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.configuraciones_router_id_seq OWNED BY public.configuraciones_router.id;

CREATE TABLE public.convenciones_nombre (
    id bigint NOT NULL,
    objetivo character varying(255) NOT NULL,
    patron character varying(150) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT convenciones_nombre_objetivo_check CHECK (((objetivo)::text = ANY ((ARRAY['dispositivo'::character varying, 'punto_red'::character varying, 'cable'::character varying, 'rack'::character varying])::text[])))
);

CREATE SEQUENCE public.convenciones_nombre_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.convenciones_nombre_id_seq OWNED BY public.convenciones_nombre.id;

CREATE TABLE public.custodios (
    id bigint NOT NULL,
    unidad_organizacional_id bigint NOT NULL,
    nombre_completo character varying(150) NOT NULL,
    cargo character varying(150),
    activo boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.custodios_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.custodios_id_seq OWNED BY public.custodios.id;

CREATE TABLE public.definiciones_atributo (
    id bigint NOT NULL,
    tipo_dispositivo_id bigint NOT NULL,
    clave character varying(50) NOT NULL,
    etiqueta character varying(100) NOT NULL,
    tipo_dato character varying(255) NOT NULL,
    obligatorio boolean DEFAULT false NOT NULL,
    opciones jsonb,
    orden smallint DEFAULT '0'::smallint NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT definiciones_atributo_tipo_dato_check CHECK (((tipo_dato)::text = ANY ((ARRAY['texto'::character varying, 'numero'::character varying, 'entero'::character varying, 'booleano'::character varying, 'fecha'::character varying, 'lista'::character varying])::text[])))
);

CREATE SEQUENCE public.definiciones_atributo_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.definiciones_atributo_id_seq OWNED BY public.definiciones_atributo.id;

CREATE TABLE public.diagramas (
    id bigint NOT NULL,
    ambiente_id bigint NOT NULL,
    tipo character varying(255) NOT NULL,
    disposicion jsonb DEFAULT '{}'::jsonb NOT NULL,
    version_bloqueo bigint DEFAULT '0'::bigint NOT NULL,
    actualizado_por bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT diagramas_tipo_check CHECK (((tipo)::text = ANY ((ARRAY['fisico'::character varying, 'logico'::character varying])::text[])))
);

CREATE SEQUENCE public.diagramas_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.diagramas_id_seq OWNED BY public.diagramas.id;

CREATE TABLE public.dispositivos (
    id bigint NOT NULL,
    codigo_interno character varying(20) NOT NULL,
    codigo_patrimonial character varying(50),
    nombre character varying(80) NOT NULL,
    modelo_dispositivo_id bigint NOT NULL,
    fabricante_id bigint NOT NULL,
    numero_serie character varying(100),
    direccion_mac macaddr,
    estado character varying(255) DEFAULT 'en_almacen'::character varying NOT NULL,
    ambiente_id bigint,
    rack_id bigint,
    posicion_rack_u smallint,
    unidades_rack smallint,
    capacidad_rack_u smallint,
    custodio_id bigint,
    ap_referencia_id bigint,
    nombre_stack character varying(80),
    atributos jsonb DEFAULT '{}'::jsonb NOT NULL,
    fecha_adquisicion date,
    proveedor character varying(150),
    garantia_hasta date,
    referencia_baja character varying(100),
    version_bloqueo bigint DEFAULT '0'::bigint NOT NULL,
    creado_por bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    plano_x integer,
    plano_y integer,
    direccion_ip character varying(45),
    modo_ip character varying(255) DEFAULT 'dhcp'::character varying NOT NULL,
    prefijo_ip smallint,
    puerta_enlace_ip character varying(45),
    dns_ip character varying(45),
    ip_fabrica character varying(45),
    modo_ipv6 character varying(255) DEFAULT 'ninguna'::character varying NOT NULL,
    direccion_ipv6 character varying(45),
    prefijo_ipv6 smallint,
    puerta_enlace_ipv6 character varying(45),
    CONSTRAINT dispositivos_estado_check CHECK (((estado)::text = ANY ((ARRAY['en_almacen'::character varying, 'en_uso'::character varying, 'en_mantenimiento'::character varying, 'averiado'::character varying, 'dado_de_baja'::character varying])::text[]))),
    CONSTRAINT dispositivos_modo_ip_check CHECK (((modo_ip)::text = ANY ((ARRAY['dhcp'::character varying, 'estatica'::character varying])::text[]))),
    CONSTRAINT dispositivos_modo_ipv6_check CHECK (((modo_ipv6)::text = ANY ((ARRAY['ninguna'::character varying, 'auto'::character varying, 'manual'::character varying])::text[]))),
    CONSTRAINT dispositivos_rack_completo CHECK ((((rack_id IS NULL) AND (posicion_rack_u IS NULL)) OR ((rack_id IS NOT NULL) AND (posicion_rack_u >= 1) AND (unidades_rack >= 1))))
);

CREATE SEQUENCE public.dispositivos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.dispositivos_id_seq OWNED BY public.dispositivos.id;

CREATE TABLE public.dominios_direccionamiento (
    id bigint NOT NULL,
    nombre character varying(100) NOT NULL,
    por_defecto boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.dominios_direccionamiento_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.dominios_direccionamiento_id_seq OWNED BY public.dominios_direccionamiento.id;

CREATE TABLE public.edificios (
    id bigint NOT NULL,
    sede_id bigint NOT NULL,
    nombre character varying(150) NOT NULL,
    codigo character varying(20) NOT NULL,
    dado_de_baja_en timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.edificios_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.edificios_id_seq OWNED BY public.edificios.id;

CREATE TABLE public.enlaces_logicos (
    id bigint NOT NULL,
    interfaz_a_id bigint NOT NULL,
    interfaz_b_id bigint NOT NULL,
    tipo_cable_id bigint NOT NULL,
    conexion_id bigint,
    descripcion character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT enlaces_logicos_extremos_distintos CHECK ((interfaz_a_id <> interfaz_b_id))
);

CREATE SEQUENCE public.enlaces_logicos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.enlaces_logicos_id_seq OWNED BY public.enlaces_logicos.id;

CREATE TABLE public.eventos_dispositivo (
    id bigint NOT NULL,
    dispositivo_id bigint NOT NULL,
    tipo_evento character varying(255) NOT NULL,
    ambiente_origen_id bigint,
    ambiente_destino_id bigint,
    estado_anterior character varying(30),
    estado_nuevo character varying(30),
    custodio_anterior_id bigint,
    custodio_nuevo_id bigint,
    motivo text,
    datos jsonb,
    realizado_por bigint,
    ocurrido_en timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT eventos_dispositivo_tipo_evento_check CHECK (((tipo_evento)::text = ANY ((ARRAY['alta'::character varying, 'cambio_ubicacion'::character varying, 'cambio_estado'::character varying, 'cambio_custodio'::character varying, 'mantenimiento'::character varying, 'reemplazo'::character varying, 'conexion'::character varying, 'desconexion'::character varying, 'fusion_modelo'::character varying])::text[])))
);

CREATE SEQUENCE public.eventos_dispositivo_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.eventos_dispositivo_id_seq OWNED BY public.eventos_dispositivo.id;

CREATE TABLE public.extremos_conexion (
    id bigint NOT NULL,
    conexion_id bigint NOT NULL,
    interfaz_id bigint NOT NULL,
    cara character varying(255) DEFAULT 'unica'::character varying NOT NULL,
    extremo character(1) NOT NULL,
    activo boolean DEFAULT true NOT NULL,
    CONSTRAINT extremos_conexion_cara_check CHECK (((cara)::text = ANY ((ARRAY['unica'::character varying, 'frontal'::character varying, 'posterior'::character varying])::text[]))),
    CONSTRAINT extremos_conexion_extremo_valido CHECK ((extremo = ANY (ARRAY['a'::bpchar, 'b'::bpchar])))
);

CREATE SEQUENCE public.extremos_conexion_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.extremos_conexion_id_seq OWNED BY public.extremos_conexion.id;

CREATE TABLE public.fabricantes (
    id bigint NOT NULL,
    nombre character varying(100) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.fabricantes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.fabricantes_id_seq OWNED BY public.fabricantes.id;

CREATE TABLE public.failed_jobs (
    id bigint NOT NULL,
    uuid character varying(255) NOT NULL,
    connection character varying(255) NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    exception text NOT NULL,
    failed_at timestamp(0) without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);

CREATE SEQUENCE public.failed_jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.failed_jobs_id_seq OWNED BY public.failed_jobs.id;

CREATE TABLE public.interfaces (
    id bigint NOT NULL,
    dispositivo_id bigint NOT NULL,
    nombre character varying(50) NOT NULL,
    clase character varying(255) NOT NULL,
    medio character varying(255) NOT NULL,
    posicion smallint,
    tiene_caras boolean DEFAULT false NOT NULL,
    tipo_logico character varying(255),
    padre_id bigint,
    agregacion_id bigint,
    vlan_id bigint,
    transceptor character varying(80),
    habilitada boolean DEFAULT true NOT NULL,
    es_gestion boolean DEFAULT false NOT NULL,
    modo_puerto character varying(255),
    vlan_acceso_id bigint,
    vlan_nativa_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    direccion_mac macaddr,
    CONSTRAINT interfaces_clase_check CHECK (((clase)::text = ANY ((ARRAY['fisica'::character varying, 'logica'::character varying])::text[]))),
    CONSTRAINT interfaces_logica_coherente CHECK (((((clase)::text = 'fisica'::text) AND (tipo_logico IS NULL)) OR (((clase)::text = 'logica'::text) AND (tipo_logico IS NOT NULL)))),
    CONSTRAINT interfaces_medio_check CHECK (((medio)::text = ANY ((ARRAY['cobre'::character varying, 'fibra'::character varying, 'inalambrico'::character varying, 'consola'::character varying, 'virtual'::character varying])::text[]))),
    CONSTRAINT interfaces_modo_acceso CHECK ((((modo_puerto)::text IS DISTINCT FROM 'acceso'::text) OR (vlan_acceso_id IS NOT NULL))),
    CONSTRAINT interfaces_modo_puerto_check CHECK (((modo_puerto)::text = ANY ((ARRAY['acceso'::character varying, 'troncal'::character varying])::text[]))),
    CONSTRAINT interfaces_modo_troncal CHECK ((((modo_puerto)::text IS DISTINCT FROM 'troncal'::text) OR (vlan_nativa_id IS NOT NULL))),
    CONSTRAINT interfaces_tipo_logico_check CHECK (((tipo_logico)::text = ANY ((ARRAY['vlan'::character varying, 'subinterfaz'::character varying, 'agregacion'::character varying, 'loopback'::character varying])::text[])))
);

CREATE SEQUENCE public.interfaces_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.interfaces_id_seq OWNED BY public.interfaces.id;

CREATE TABLE public.interfaz_vlan (
    interfaz_id bigint NOT NULL,
    vlan_id bigint NOT NULL
);

CREATE TABLE public.job_batches (
    id character varying(255) NOT NULL,
    name character varying(255) NOT NULL,
    total_jobs integer NOT NULL,
    pending_jobs integer NOT NULL,
    failed_jobs integer NOT NULL,
    failed_job_ids text NOT NULL,
    options text,
    cancelled_at integer,
    created_at integer NOT NULL,
    finished_at integer
);

CREATE TABLE public.jobs (
    id bigint NOT NULL,
    queue character varying(255) NOT NULL,
    payload text NOT NULL,
    attempts smallint NOT NULL,
    reserved_at integer,
    available_at integer NOT NULL,
    created_at integer NOT NULL
);

CREATE SEQUENCE public.jobs_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.jobs_id_seq OWNED BY public.jobs.id;

CREATE TABLE public.mantenimientos (
    id bigint NOT NULL,
    dispositivo_id bigint NOT NULL,
    tipo character varying(255) NOT NULL,
    tipo_ejecutor character varying(255) NOT NULL,
    proveedor character varying(150),
    fecha_inicio date NOT NULL,
    fecha_fin date,
    descripcion text NOT NULL,
    resultado text,
    responsable_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT mantenimientos_fechas CHECK (((fecha_fin IS NULL) OR (fecha_fin >= fecha_inicio))),
    CONSTRAINT mantenimientos_proveedor_externo CHECK ((((tipo_ejecutor)::text = 'interno'::text) OR (proveedor IS NOT NULL))),
    CONSTRAINT mantenimientos_tipo_check CHECK (((tipo)::text = ANY ((ARRAY['preventivo'::character varying, 'correctivo'::character varying])::text[]))),
    CONSTRAINT mantenimientos_tipo_ejecutor_check CHECK (((tipo_ejecutor)::text = ANY ((ARRAY['interno'::character varying, 'externo'::character varying])::text[])))
);

CREATE SEQUENCE public.mantenimientos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.mantenimientos_id_seq OWNED BY public.mantenimientos.id;

CREATE TABLE public.migrations (
    id integer NOT NULL,
    migration character varying(255) NOT NULL,
    batch integer NOT NULL
);

CREATE SEQUENCE public.migrations_id_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.migrations_id_seq OWNED BY public.migrations.id;

CREATE TABLE public.modelos_dispositivo (
    id bigint NOT NULL,
    tipo_dispositivo_id bigint NOT NULL,
    fabricante_id bigint NOT NULL,
    nombre character varying(150) NOT NULL,
    unidades_rack smallint,
    estado_revision character varying(255) DEFAULT 'aprobado'::character varying NOT NULL,
    creado_por bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT modelos_dispositivo_estado_revision_check CHECK (((estado_revision)::text = ANY ((ARRAY['aprobado'::character varying, 'por_revisar'::character varying])::text[])))
);

CREATE SEQUENCE public.modelos_dispositivo_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.modelos_dispositivo_id_seq OWNED BY public.modelos_dispositivo.id;

CREATE TABLE public.password_reset_tokens (
    email character varying(255) NOT NULL,
    token character varying(255) NOT NULL,
    created_at timestamp(0) without time zone
);

CREATE TABLE public.permisos (
    id bigint NOT NULL,
    codigo character varying(80) NOT NULL,
    nombre character varying(150) NOT NULL,
    modulo character varying(50) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE TABLE public.permisos_excepcionales (
    id bigint NOT NULL,
    usuario_id bigint NOT NULL,
    permiso_id bigint NOT NULL,
    ambito_tipo character varying(255) NOT NULL,
    ambito_id bigint,
    inicia_en timestamp(0) without time zone NOT NULL,
    finaliza_en timestamp(0) without time zone NOT NULL,
    motivo text NOT NULL,
    otorgado_por bigint NOT NULL,
    revocado_en timestamp(0) without time zone,
    revocado_por bigint,
    motivo_revocacion text,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT permisos_excepcionales_ambito_coherente CHECK ((((ambito_tipo)::text = 'institucion'::text) = (ambito_id IS NULL))),
    CONSTRAINT permisos_excepcionales_ambito_tipo_check CHECK (((ambito_tipo)::text = ANY ((ARRAY['institucion'::character varying, 'sede'::character varying, 'edificio'::character varying, 'piso'::character varying, 'ambiente'::character varying])::text[]))),
    CONSTRAINT permisos_excepcionales_no_a_si_mismo CHECK ((usuario_id <> otorgado_por)),
    CONSTRAINT permisos_excepcionales_vigencia CHECK (((finaliza_en > inicia_en) AND (finaliza_en <= (inicia_en + '30 days'::interval))))
);

CREATE SEQUENCE public.permisos_excepcionales_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.permisos_excepcionales_id_seq OWNED BY public.permisos_excepcionales.id;

CREATE SEQUENCE public.permisos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.permisos_id_seq OWNED BY public.permisos.id;

CREATE TABLE public.personal_access_tokens (
    id bigint NOT NULL,
    tokenable_type character varying(255) NOT NULL,
    tokenable_id bigint NOT NULL,
    name text NOT NULL,
    token character varying(64) NOT NULL,
    abilities text,
    last_used_at timestamp(0) without time zone,
    expires_at timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.personal_access_tokens_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.personal_access_tokens_id_seq OWNED BY public.personal_access_tokens.id;

CREATE TABLE public.pisos (
    id bigint NOT NULL,
    edificio_id bigint NOT NULL,
    nombre character varying(100) NOT NULL,
    nivel smallint NOT NULL,
    plano_fondo_ruta character varying(255),
    dado_de_baja_en timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    plano_version bigint DEFAULT '0'::bigint NOT NULL,
    plano_fondo_x integer DEFAULT 0 NOT NULL,
    plano_fondo_y integer DEFAULT 0 NOT NULL,
    plano_fondo_ancho integer,
    plano_dibujo jsonb,
    plano_dibujo_version bigint DEFAULT '0'::bigint NOT NULL
);

CREATE SEQUENCE public.pisos_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.pisos_id_seq OWNED BY public.pisos.id;

CREATE TABLE public.plantillas_puerto (
    id bigint NOT NULL,
    modelo_dispositivo_id bigint NOT NULL,
    nombre character varying(50) NOT NULL,
    posicion smallint NOT NULL,
    medio character varying(255) NOT NULL,
    tiene_caras boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT plantillas_puerto_medio_check CHECK (((medio)::text = ANY ((ARRAY['cobre'::character varying, 'fibra'::character varying, 'inalambrico'::character varying, 'consola'::character varying])::text[])))
);

CREATE SEQUENCE public.plantillas_puerto_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.plantillas_puerto_id_seq OWNED BY public.plantillas_puerto.id;

CREATE TABLE public.rangos_dhcp (
    id bigint NOT NULL,
    subred_id bigint NOT NULL,
    ip_inicio inet NOT NULL,
    ip_fin inet NOT NULL,
    servidor_dispositivo_id bigint,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT rangos_dhcp_orden CHECK ((ip_inicio <= ip_fin))
);

CREATE SEQUENCE public.rangos_dhcp_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.rangos_dhcp_id_seq OWNED BY public.rangos_dhcp.id;

CREATE TABLE public.redes_inalambricas (
    id bigint NOT NULL,
    dispositivo_id bigint NOT NULL,
    ssid character varying(32) NOT NULL,
    seguridad character varying(255) NOT NULL,
    clave text,
    banda character varying(255) NOT NULL,
    canal smallint,
    vlan_id bigint,
    activa boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT redes_inalambricas_banda_check CHECK (((banda)::text = ANY ((ARRAY['2.4'::character varying, '5'::character varying])::text[]))),
    CONSTRAINT redes_inalambricas_seguridad_check CHECK (((seguridad)::text = ANY ((ARRAY['abierta'::character varying, 'wpa2'::character varying, 'wpa3'::character varying])::text[])))
);

CREATE SEQUENCE public.redes_inalambricas_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.redes_inalambricas_id_seq OWNED BY public.redes_inalambricas.id;

CREATE TABLE public.redes_vlan (
    id bigint NOT NULL,
    dispositivo_id bigint NOT NULL,
    vlan_id bigint NOT NULL,
    ip_lan character varying(45) NOT NULL,
    prefijo_lan smallint NOT NULL,
    dhcp_activo boolean DEFAULT true NOT NULL,
    dhcp_inicio character varying(45),
    dhcp_fin character varying(45),
    dns character varying(45),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.redes_vlan_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.redes_vlan_id_seq OWNED BY public.redes_vlan.id;

CREATE TABLE public.rol_permiso (
    rol_id bigint NOT NULL,
    permiso_id bigint NOT NULL
);

CREATE TABLE public.roles (
    id bigint NOT NULL,
    nombre character varying(80) NOT NULL,
    descripcion text,
    es_sistema boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.roles_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.roles_id_seq OWNED BY public.roles.id;

CREATE TABLE public.sedes (
    id bigint NOT NULL,
    nombre character varying(150) NOT NULL,
    codigo character varying(20) NOT NULL,
    direccion character varying(255),
    dado_de_baja_en timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.sedes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.sedes_id_seq OWNED BY public.sedes.id;

CREATE TABLE public.sessions (
    id character varying(255) NOT NULL,
    user_id bigint,
    ip_address character varying(45),
    user_agent text,
    payload text NOT NULL,
    last_activity integer NOT NULL
);

CREATE TABLE public.subredes (
    id bigint NOT NULL,
    dominio_direccionamiento_id bigint NOT NULL,
    vlan_id bigint,
    puerta_enlace inet,
    descripcion character varying(255),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    red cidr NOT NULL,
    CONSTRAINT subredes_puerta_en_red CHECK (((puerta_enlace IS NULL) OR (puerta_enlace << (red)::inet)))
);

CREATE SEQUENCE public.subredes_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.subredes_id_seq OWNED BY public.subredes.id;

CREATE TABLE public.tipos_ambiente (
    id bigint NOT NULL,
    nombre character varying(80) NOT NULL,
    es_tecnico boolean DEFAULT false NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.tipos_ambiente_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.tipos_ambiente_id_seq OWNED BY public.tipos_ambiente.id;

CREATE TABLE public.tipos_cable (
    id bigint NOT NULL,
    nombre character varying(80) NOT NULL,
    medio character varying(255) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    CONSTRAINT tipos_cable_medio_check CHECK (((medio)::text = ANY ((ARRAY['cobre'::character varying, 'fibra'::character varying, 'consola'::character varying])::text[])))
);

CREATE SEQUENCE public.tipos_cable_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.tipos_cable_id_seq OWNED BY public.tipos_cable.id;

CREATE TABLE public.tipos_dispositivo (
    id bigint NOT NULL,
    categoria_dispositivo_id bigint NOT NULL,
    nombre character varying(100) NOT NULL,
    icono character varying(60) NOT NULL,
    es_pasivo boolean DEFAULT false NOT NULL,
    es_rack boolean DEFAULT false NOT NULL,
    prefijo_nombre character varying(10),
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.tipos_dispositivo_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.tipos_dispositivo_id_seq OWNED BY public.tipos_dispositivo.id;

CREATE TABLE public.trazos_cables (
    id bigint NOT NULL,
    vista character varying(40) NOT NULL,
    enlace character varying(255) NOT NULL,
    puntos json NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.trazos_cables_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.trazos_cables_id_seq OWNED BY public.trazos_cables.id;

CREATE TABLE public.unidades_organizacionales (
    id bigint NOT NULL,
    padre_id bigint,
    nombre character varying(150) NOT NULL,
    codigo character varying(30),
    activo boolean DEFAULT true NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.unidades_organizacionales_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.unidades_organizacionales_id_seq OWNED BY public.unidades_organizacionales.id;

CREATE TABLE public.usuarios (
    id bigint NOT NULL,
    nombre character varying(150) NOT NULL,
    usuario character varying(50) NOT NULL,
    correo character varying(150),
    password character varying(255) NOT NULL,
    remember_token character varying(100),
    activo boolean DEFAULT true NOT NULL,
    debe_cambiar_password boolean DEFAULT false NOT NULL,
    intentos_fallidos smallint DEFAULT '0'::smallint NOT NULL,
    bloqueado_hasta timestamp(0) without time zone,
    ultimo_acceso timestamp(0) without time zone,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone
);

CREATE SEQUENCE public.usuarios_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.usuarios_id_seq OWNED BY public.usuarios.id;

CREATE TABLE public.vlans (
    id bigint NOT NULL,
    dominio_direccionamiento_id bigint NOT NULL,
    numero smallint NOT NULL,
    nombre character varying(100) NOT NULL,
    created_at timestamp(0) without time zone,
    updated_at timestamp(0) without time zone,
    color character(7) NOT NULL,
    CONSTRAINT vlans_numero_valido CHECK (((numero >= 1) AND (numero <= 4094)))
);

CREATE SEQUENCE public.vlans_id_seq
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.vlans_id_seq OWNED BY public.vlans.id;

ALTER TABLE ONLY public.adjuntos ALTER COLUMN id SET DEFAULT nextval('public.adjuntos_id_seq'::regclass);

ALTER TABLE ONLY public.ambientes ALTER COLUMN id SET DEFAULT nextval('public.ambientes_id_seq'::regclass);

ALTER TABLE ONLY public.asignaciones_ip ALTER COLUMN id SET DEFAULT nextval('public.asignaciones_ip_id_seq'::regclass);

ALTER TABLE ONLY public.asignaciones_rol ALTER COLUMN id SET DEFAULT nextval('public.asignaciones_rol_id_seq'::regclass);

ALTER TABLE ONLY public.asociaciones_inalambricas ALTER COLUMN id SET DEFAULT nextval('public.asociaciones_inalambricas_id_seq'::regclass);

ALTER TABLE ONLY public.auditorias ALTER COLUMN id SET DEFAULT nextval('public.auditorias_id_seq'::regclass);

ALTER TABLE ONLY public.categorias_cable ALTER COLUMN id SET DEFAULT nextval('public.categorias_cable_id_seq'::regclass);

ALTER TABLE ONLY public.categorias_dispositivo ALTER COLUMN id SET DEFAULT nextval('public.categorias_dispositivo_id_seq'::regclass);

ALTER TABLE ONLY public.concesiones_dhcp ALTER COLUMN id SET DEFAULT nextval('public.concesiones_dhcp_id_seq'::regclass);

ALTER TABLE ONLY public.conexiones ALTER COLUMN id SET DEFAULT nextval('public.conexiones_id_seq'::regclass);

ALTER TABLE ONLY public.configuraciones_router ALTER COLUMN id SET DEFAULT nextval('public.configuraciones_router_id_seq'::regclass);

ALTER TABLE ONLY public.convenciones_nombre ALTER COLUMN id SET DEFAULT nextval('public.convenciones_nombre_id_seq'::regclass);

ALTER TABLE ONLY public.custodios ALTER COLUMN id SET DEFAULT nextval('public.custodios_id_seq'::regclass);

ALTER TABLE ONLY public.definiciones_atributo ALTER COLUMN id SET DEFAULT nextval('public.definiciones_atributo_id_seq'::regclass);

ALTER TABLE ONLY public.diagramas ALTER COLUMN id SET DEFAULT nextval('public.diagramas_id_seq'::regclass);

ALTER TABLE ONLY public.dispositivos ALTER COLUMN id SET DEFAULT nextval('public.dispositivos_id_seq'::regclass);

ALTER TABLE ONLY public.dominios_direccionamiento ALTER COLUMN id SET DEFAULT nextval('public.dominios_direccionamiento_id_seq'::regclass);

ALTER TABLE ONLY public.edificios ALTER COLUMN id SET DEFAULT nextval('public.edificios_id_seq'::regclass);

ALTER TABLE ONLY public.enlaces_logicos ALTER COLUMN id SET DEFAULT nextval('public.enlaces_logicos_id_seq'::regclass);

ALTER TABLE ONLY public.eventos_dispositivo ALTER COLUMN id SET DEFAULT nextval('public.eventos_dispositivo_id_seq'::regclass);

ALTER TABLE ONLY public.extremos_conexion ALTER COLUMN id SET DEFAULT nextval('public.extremos_conexion_id_seq'::regclass);

ALTER TABLE ONLY public.fabricantes ALTER COLUMN id SET DEFAULT nextval('public.fabricantes_id_seq'::regclass);

ALTER TABLE ONLY public.failed_jobs ALTER COLUMN id SET DEFAULT nextval('public.failed_jobs_id_seq'::regclass);

ALTER TABLE ONLY public.interfaces ALTER COLUMN id SET DEFAULT nextval('public.interfaces_id_seq'::regclass);

ALTER TABLE ONLY public.jobs ALTER COLUMN id SET DEFAULT nextval('public.jobs_id_seq'::regclass);

ALTER TABLE ONLY public.mantenimientos ALTER COLUMN id SET DEFAULT nextval('public.mantenimientos_id_seq'::regclass);

ALTER TABLE ONLY public.migrations ALTER COLUMN id SET DEFAULT nextval('public.migrations_id_seq'::regclass);

ALTER TABLE ONLY public.modelos_dispositivo ALTER COLUMN id SET DEFAULT nextval('public.modelos_dispositivo_id_seq'::regclass);

ALTER TABLE ONLY public.permisos ALTER COLUMN id SET DEFAULT nextval('public.permisos_id_seq'::regclass);

ALTER TABLE ONLY public.permisos_excepcionales ALTER COLUMN id SET DEFAULT nextval('public.permisos_excepcionales_id_seq'::regclass);

ALTER TABLE ONLY public.personal_access_tokens ALTER COLUMN id SET DEFAULT nextval('public.personal_access_tokens_id_seq'::regclass);

ALTER TABLE ONLY public.pisos ALTER COLUMN id SET DEFAULT nextval('public.pisos_id_seq'::regclass);

ALTER TABLE ONLY public.plantillas_puerto ALTER COLUMN id SET DEFAULT nextval('public.plantillas_puerto_id_seq'::regclass);

ALTER TABLE ONLY public.rangos_dhcp ALTER COLUMN id SET DEFAULT nextval('public.rangos_dhcp_id_seq'::regclass);

ALTER TABLE ONLY public.redes_inalambricas ALTER COLUMN id SET DEFAULT nextval('public.redes_inalambricas_id_seq'::regclass);

ALTER TABLE ONLY public.redes_vlan ALTER COLUMN id SET DEFAULT nextval('public.redes_vlan_id_seq'::regclass);

ALTER TABLE ONLY public.roles ALTER COLUMN id SET DEFAULT nextval('public.roles_id_seq'::regclass);

ALTER TABLE ONLY public.sedes ALTER COLUMN id SET DEFAULT nextval('public.sedes_id_seq'::regclass);

ALTER TABLE ONLY public.subredes ALTER COLUMN id SET DEFAULT nextval('public.subredes_id_seq'::regclass);

ALTER TABLE ONLY public.tipos_ambiente ALTER COLUMN id SET DEFAULT nextval('public.tipos_ambiente_id_seq'::regclass);

ALTER TABLE ONLY public.tipos_cable ALTER COLUMN id SET DEFAULT nextval('public.tipos_cable_id_seq'::regclass);

ALTER TABLE ONLY public.tipos_dispositivo ALTER COLUMN id SET DEFAULT nextval('public.tipos_dispositivo_id_seq'::regclass);

ALTER TABLE ONLY public.trazos_cables ALTER COLUMN id SET DEFAULT nextval('public.trazos_cables_id_seq'::regclass);

ALTER TABLE ONLY public.unidades_organizacionales ALTER COLUMN id SET DEFAULT nextval('public.unidades_organizacionales_id_seq'::regclass);

ALTER TABLE ONLY public.usuarios ALTER COLUMN id SET DEFAULT nextval('public.usuarios_id_seq'::regclass);

ALTER TABLE ONLY public.vlans ALTER COLUMN id SET DEFAULT nextval('public.vlans_id_seq'::regclass);

ALTER TABLE ONLY public.adjuntos
    ADD CONSTRAINT adjuntos_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.ambientes
    ADD CONSTRAINT ambientes_piso_id_nombre_unique UNIQUE (piso_id, nombre);

ALTER TABLE ONLY public.ambientes
    ADD CONSTRAINT ambientes_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.asignaciones_ip
    ADD CONSTRAINT asignaciones_ip_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.asignaciones_rol
    ADD CONSTRAINT asignaciones_rol_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.asignaciones_rol
    ADD CONSTRAINT asignaciones_rol_usuario_id_rol_id_ambito_tipo_ambito_id_unique UNIQUE (usuario_id, rol_id, ambito_tipo, ambito_id);

ALTER TABLE ONLY public.asociaciones_inalambricas
    ADD CONSTRAINT asociaciones_inalambricas_dispositivo_id_unique UNIQUE (dispositivo_id);

ALTER TABLE ONLY public.asociaciones_inalambricas
    ADD CONSTRAINT asociaciones_inalambricas_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.auditorias
    ADD CONSTRAINT auditorias_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.cache_locks
    ADD CONSTRAINT cache_locks_pkey PRIMARY KEY (key);

ALTER TABLE ONLY public.cache
    ADD CONSTRAINT cache_pkey PRIMARY KEY (key);

ALTER TABLE ONLY public.categorias_cable
    ADD CONSTRAINT categorias_cable_id_tipo_cable_id_unique UNIQUE (id, tipo_cable_id);

ALTER TABLE ONLY public.categorias_cable
    ADD CONSTRAINT categorias_cable_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.categorias_cable
    ADD CONSTRAINT categorias_cable_tipo_cable_id_nombre_unique UNIQUE (tipo_cable_id, nombre);

ALTER TABLE ONLY public.categorias_dispositivo
    ADD CONSTRAINT categorias_dispositivo_nombre_unique UNIQUE (nombre);

ALTER TABLE ONLY public.categorias_dispositivo
    ADD CONSTRAINT categorias_dispositivo_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.concesiones_dhcp
    ADD CONSTRAINT concesiones_dhcp_dispositivo_id_unique UNIQUE (dispositivo_id);

ALTER TABLE ONLY public.concesiones_dhcp
    ADD CONSTRAINT concesiones_dhcp_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.concesiones_dhcp
    ADD CONSTRAINT concesiones_dhcp_servidor_id_direccion_unique UNIQUE (servidor_id, direccion);

ALTER TABLE ONLY public.conexiones
    ADD CONSTRAINT conexiones_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.configuraciones_router
    ADD CONSTRAINT configuraciones_router_dispositivo_id_unique UNIQUE (dispositivo_id);

ALTER TABLE ONLY public.configuraciones_router
    ADD CONSTRAINT configuraciones_router_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.configuraciones_router
    ADD CONSTRAINT configuraciones_router_red_ipv6_unique UNIQUE (red_ipv6);

ALTER TABLE ONLY public.convenciones_nombre
    ADD CONSTRAINT convenciones_nombre_objetivo_unique UNIQUE (objetivo);

ALTER TABLE ONLY public.convenciones_nombre
    ADD CONSTRAINT convenciones_nombre_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.custodios
    ADD CONSTRAINT custodios_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.definiciones_atributo
    ADD CONSTRAINT definiciones_atributo_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.definiciones_atributo
    ADD CONSTRAINT definiciones_atributo_tipo_dispositivo_id_clave_unique UNIQUE (tipo_dispositivo_id, clave);

ALTER TABLE ONLY public.diagramas
    ADD CONSTRAINT diagramas_ambiente_id_tipo_unique UNIQUE (ambiente_id, tipo);

ALTER TABLE ONLY public.diagramas
    ADD CONSTRAINT diagramas_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.dispositivos
    ADD CONSTRAINT dispositivos_codigo_interno_unique UNIQUE (codigo_interno);

ALTER TABLE ONLY public.dispositivos
    ADD CONSTRAINT dispositivos_codigo_patrimonial_unique UNIQUE (codigo_patrimonial);

ALTER TABLE ONLY public.dispositivos
    ADD CONSTRAINT dispositivos_direccion_mac_unique UNIQUE (direccion_mac);

ALTER TABLE ONLY public.dispositivos
    ADD CONSTRAINT dispositivos_nombre_unique UNIQUE (nombre);

ALTER TABLE ONLY public.dispositivos
    ADD CONSTRAINT dispositivos_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.dispositivos
    ADD CONSTRAINT dispositivos_rack_sin_superposicion EXCLUDE USING gist (rack_id WITH =, int4range((posicion_rack_u)::integer, ((posicion_rack_u + unidades_rack))::integer) WITH &&) WHERE ((rack_id IS NOT NULL));

ALTER TABLE ONLY public.dominios_direccionamiento
    ADD CONSTRAINT dominios_direccionamiento_nombre_unique UNIQUE (nombre);

ALTER TABLE ONLY public.dominios_direccionamiento
    ADD CONSTRAINT dominios_direccionamiento_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.edificios
    ADD CONSTRAINT edificios_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.edificios
    ADD CONSTRAINT edificios_sede_id_codigo_unique UNIQUE (sede_id, codigo);

ALTER TABLE ONLY public.edificios
    ADD CONSTRAINT edificios_sede_id_nombre_unique UNIQUE (sede_id, nombre);

ALTER TABLE ONLY public.enlaces_logicos
    ADD CONSTRAINT enlaces_logicos_interfaz_a_id_unique UNIQUE (interfaz_a_id);

ALTER TABLE ONLY public.enlaces_logicos
    ADD CONSTRAINT enlaces_logicos_interfaz_b_id_unique UNIQUE (interfaz_b_id);

ALTER TABLE ONLY public.enlaces_logicos
    ADD CONSTRAINT enlaces_logicos_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.eventos_dispositivo
    ADD CONSTRAINT eventos_dispositivo_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.extremos_conexion
    ADD CONSTRAINT extremos_conexion_conexion_id_extremo_unique UNIQUE (conexion_id, extremo);

ALTER TABLE ONLY public.extremos_conexion
    ADD CONSTRAINT extremos_conexion_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.fabricantes
    ADD CONSTRAINT fabricantes_nombre_unique UNIQUE (nombre);

ALTER TABLE ONLY public.fabricantes
    ADD CONSTRAINT fabricantes_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.failed_jobs
    ADD CONSTRAINT failed_jobs_uuid_unique UNIQUE (uuid);

ALTER TABLE ONLY public.interfaces
    ADD CONSTRAINT interfaces_direccion_mac_unique UNIQUE (direccion_mac);

ALTER TABLE ONLY public.interfaces
    ADD CONSTRAINT interfaces_dispositivo_id_nombre_unique UNIQUE (dispositivo_id, nombre);

ALTER TABLE ONLY public.interfaces
    ADD CONSTRAINT interfaces_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.interfaz_vlan
    ADD CONSTRAINT interfaz_vlan_pkey PRIMARY KEY (interfaz_id, vlan_id);

ALTER TABLE ONLY public.job_batches
    ADD CONSTRAINT job_batches_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.jobs
    ADD CONSTRAINT jobs_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.mantenimientos
    ADD CONSTRAINT mantenimientos_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.migrations
    ADD CONSTRAINT migrations_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.modelos_dispositivo
    ADD CONSTRAINT modelos_dispositivo_fabricante_id_nombre_unique UNIQUE (fabricante_id, nombre);

ALTER TABLE ONLY public.modelos_dispositivo
    ADD CONSTRAINT modelos_dispositivo_id_fabricante_id_unique UNIQUE (id, fabricante_id);

ALTER TABLE ONLY public.modelos_dispositivo
    ADD CONSTRAINT modelos_dispositivo_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.password_reset_tokens
    ADD CONSTRAINT password_reset_tokens_pkey PRIMARY KEY (email);

ALTER TABLE ONLY public.permisos
    ADD CONSTRAINT permisos_codigo_unique UNIQUE (codigo);

ALTER TABLE ONLY public.permisos_excepcionales
    ADD CONSTRAINT permisos_excepcionales_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.permisos
    ADD CONSTRAINT permisos_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.personal_access_tokens
    ADD CONSTRAINT personal_access_tokens_token_unique UNIQUE (token);

ALTER TABLE ONLY public.pisos
    ADD CONSTRAINT pisos_edificio_id_nivel_unique UNIQUE (edificio_id, nivel);

ALTER TABLE ONLY public.pisos
    ADD CONSTRAINT pisos_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.plantillas_puerto
    ADD CONSTRAINT plantillas_puerto_modelo_dispositivo_id_nombre_unique UNIQUE (modelo_dispositivo_id, nombre);

ALTER TABLE ONLY public.plantillas_puerto
    ADD CONSTRAINT plantillas_puerto_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.rangos_dhcp
    ADD CONSTRAINT rangos_dhcp_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.redes_inalambricas
    ADD CONSTRAINT redes_inalambricas_dispositivo_id_ssid_unique UNIQUE (dispositivo_id, ssid);

ALTER TABLE ONLY public.redes_inalambricas
    ADD CONSTRAINT redes_inalambricas_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.redes_vlan
    ADD CONSTRAINT redes_vlan_dispositivo_id_vlan_id_unique UNIQUE (dispositivo_id, vlan_id);

ALTER TABLE ONLY public.redes_vlan
    ADD CONSTRAINT redes_vlan_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.rol_permiso
    ADD CONSTRAINT rol_permiso_pkey PRIMARY KEY (rol_id, permiso_id);

ALTER TABLE ONLY public.roles
    ADD CONSTRAINT roles_nombre_unique UNIQUE (nombre);

ALTER TABLE ONLY public.roles
    ADD CONSTRAINT roles_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.sedes
    ADD CONSTRAINT sedes_codigo_unique UNIQUE (codigo);

ALTER TABLE ONLY public.sedes
    ADD CONSTRAINT sedes_nombre_unique UNIQUE (nombre);

ALTER TABLE ONLY public.sedes
    ADD CONSTRAINT sedes_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.sessions
    ADD CONSTRAINT sessions_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.subredes
    ADD CONSTRAINT subredes_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.subredes
    ADD CONSTRAINT subredes_sin_superposicion EXCLUDE USING gist (dominio_direccionamiento_id WITH =, red inet_ops WITH &&);

ALTER TABLE ONLY public.tipos_ambiente
    ADD CONSTRAINT tipos_ambiente_nombre_unique UNIQUE (nombre);

ALTER TABLE ONLY public.tipos_ambiente
    ADD CONSTRAINT tipos_ambiente_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.tipos_cable
    ADD CONSTRAINT tipos_cable_nombre_unique UNIQUE (nombre);

ALTER TABLE ONLY public.tipos_cable
    ADD CONSTRAINT tipos_cable_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.tipos_dispositivo
    ADD CONSTRAINT tipos_dispositivo_nombre_unique UNIQUE (nombre);

ALTER TABLE ONLY public.tipos_dispositivo
    ADD CONSTRAINT tipos_dispositivo_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.trazos_cables
    ADD CONSTRAINT trazos_cables_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.trazos_cables
    ADD CONSTRAINT trazos_cables_vista_enlace_unique UNIQUE (vista, enlace);

ALTER TABLE ONLY public.unidades_organizacionales
    ADD CONSTRAINT unidades_organizacionales_codigo_unique UNIQUE (codigo);

ALTER TABLE ONLY public.unidades_organizacionales
    ADD CONSTRAINT unidades_organizacionales_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.usuarios
    ADD CONSTRAINT usuarios_correo_unique UNIQUE (correo);

ALTER TABLE ONLY public.usuarios
    ADD CONSTRAINT usuarios_pkey PRIMARY KEY (id);

ALTER TABLE ONLY public.usuarios
    ADD CONSTRAINT usuarios_usuario_unique UNIQUE (usuario);

ALTER TABLE ONLY public.vlans
    ADD CONSTRAINT vlans_dominio_direccionamiento_id_numero_unique UNIQUE (dominio_direccionamiento_id, numero);

ALTER TABLE ONLY public.vlans
    ADD CONSTRAINT vlans_id_dominio_direccionamiento_id_unique UNIQUE (id, dominio_direccionamiento_id);

ALTER TABLE ONLY public.vlans
    ADD CONSTRAINT vlans_pkey PRIMARY KEY (id);

CREATE INDEX adjuntos_dueno ON public.adjuntos USING btree (adjuntable_tipo, adjuntable_id);

CREATE UNIQUE INDEX ambientes_un_area_comun_por_piso ON public.ambientes USING btree (piso_id) WHERE es_area_comun;

CREATE UNIQUE INDEX asignaciones_ip_reservas_sin_duplicados ON public.asignaciones_ip USING btree (dominio_direccionamiento_id, direccion) WHERE (interfaz_id IS NULL);

CREATE UNIQUE INDEX asignaciones_ip_sin_duplicados ON public.asignaciones_ip USING btree (dominio_direccionamiento_id, direccion) WHERE ((direccion IS NOT NULL) AND (interfaz_id IS NOT NULL));

CREATE UNIQUE INDEX asignaciones_rol_institucion_unica ON public.asignaciones_rol USING btree (usuario_id, rol_id) WHERE ((ambito_tipo)::text = 'institucion'::text);

CREATE INDEX asociaciones_inalambricas_red_inalambrica_id_index ON public.asociaciones_inalambricas USING btree (red_inalambrica_id);

CREATE INDEX auditorias_auditable ON public.auditorias USING btree (auditable_tipo, auditable_id);

CREATE INDEX auditorias_fecha ON public.auditorias USING btree (created_at);

CREATE INDEX auditorias_usuario_fecha ON public.auditorias USING btree (usuario_id, created_at);

CREATE INDEX cache_expiration_index ON public.cache USING btree (expiration);

CREATE INDEX cache_locks_expiration_index ON public.cache_locks USING btree (expiration);

CREATE INDEX dispositivos_ambiente ON public.dispositivos USING btree (ambiente_id);

CREATE INDEX dispositivos_atributos ON public.dispositivos USING gin (atributos);

CREATE UNIQUE INDEX dispositivos_serie_por_marca ON public.dispositivos USING btree (fabricante_id, numero_serie) WHERE (numero_serie IS NOT NULL);

CREATE UNIQUE INDEX dominios_un_por_defecto ON public.dominios_direccionamiento USING btree (por_defecto) WHERE por_defecto;

CREATE INDEX enlaces_logicos_conexion_id_index ON public.enlaces_logicos USING btree (conexion_id);

CREATE INDEX eventos_dispositivo_fecha ON public.eventos_dispositivo USING btree (ocurrido_en);

CREATE INDEX eventos_dispositivo_linea ON public.eventos_dispositivo USING btree (dispositivo_id, ocurrido_en);

CREATE UNIQUE INDEX extremos_conexion_cara_activa ON public.extremos_conexion USING btree (interfaz_id, cara) WHERE activo;

CREATE UNIQUE INDEX extremos_un_cable_por_cara ON public.extremos_conexion USING btree (interfaz_id, cara) WHERE activo;

CREATE INDEX failed_jobs_connection_queue_failed_at_index ON public.failed_jobs USING btree (connection, queue, failed_at);

CREATE INDEX jobs_queue_index ON public.jobs USING btree (queue);

CREATE INDEX personal_access_tokens_expires_at_index ON public.personal_access_tokens USING btree (expires_at);

CREATE INDEX personal_access_tokens_tokenable_type_tokenable_id_index ON public.personal_access_tokens USING btree (tokenable_type, tokenable_id);

CREATE INDEX sessions_last_activity_index ON public.sessions USING btree (last_activity);

CREATE INDEX sessions_user_id_index ON public.sessions USING btree (user_id);

CREATE RULE auditorias_sin_delete AS
    ON DELETE TO public.auditorias DO INSTEAD NOTHING;

CREATE RULE auditorias_sin_update AS
    ON UPDATE TO public.auditorias DO INSTEAD NOTHING;

CREATE TRIGGER tg_ip_en_subred BEFORE INSERT OR UPDATE ON public.asignaciones_ip FOR EACH ROW EXECUTE FUNCTION public.fn_ip_en_subred();

CREATE TRIGGER tg_rango_en_subred BEFORE INSERT OR UPDATE ON public.rangos_dhcp FOR EACH ROW EXECUTE FUNCTION public.fn_rango_en_subred();

ALTER TABLE ONLY public.adjuntos
    ADD CONSTRAINT adjuntos_subido_por_foreign FOREIGN KEY (subido_por) REFERENCES public.usuarios(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.ambientes
    ADD CONSTRAINT ambientes_piso_id_foreign FOREIGN KEY (piso_id) REFERENCES public.pisos(id);

ALTER TABLE ONLY public.ambientes
    ADD CONSTRAINT ambientes_tipo_ambiente_id_foreign FOREIGN KEY (tipo_ambiente_id) REFERENCES public.tipos_ambiente(id);

ALTER TABLE ONLY public.ambientes
    ADD CONSTRAINT ambientes_unidad_organizacional_id_foreign FOREIGN KEY (unidad_organizacional_id) REFERENCES public.unidades_organizacionales(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.asignaciones_ip
    ADD CONSTRAINT asignaciones_ip_dominio_direccionamiento_id_foreign FOREIGN KEY (dominio_direccionamiento_id) REFERENCES public.dominios_direccionamiento(id);

ALTER TABLE ONLY public.asignaciones_ip
    ADD CONSTRAINT asignaciones_ip_interfaz_id_foreign FOREIGN KEY (interfaz_id) REFERENCES public.interfaces(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.asignaciones_ip
    ADD CONSTRAINT asignaciones_ip_subred_id_foreign FOREIGN KEY (subred_id) REFERENCES public.subredes(id);

ALTER TABLE ONLY public.asignaciones_rol
    ADD CONSTRAINT asignaciones_rol_rol_id_foreign FOREIGN KEY (rol_id) REFERENCES public.roles(id);

ALTER TABLE ONLY public.asignaciones_rol
    ADD CONSTRAINT asignaciones_rol_usuario_id_foreign FOREIGN KEY (usuario_id) REFERENCES public.usuarios(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.asociaciones_inalambricas
    ADD CONSTRAINT asociaciones_inalambricas_conectado_por_foreign FOREIGN KEY (conectado_por) REFERENCES public.usuarios(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.asociaciones_inalambricas
    ADD CONSTRAINT asociaciones_inalambricas_dispositivo_id_foreign FOREIGN KEY (dispositivo_id) REFERENCES public.dispositivos(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.asociaciones_inalambricas
    ADD CONSTRAINT asociaciones_inalambricas_interfaz_id_foreign FOREIGN KEY (interfaz_id) REFERENCES public.interfaces(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.asociaciones_inalambricas
    ADD CONSTRAINT asociaciones_inalambricas_red_inalambrica_id_foreign FOREIGN KEY (red_inalambrica_id) REFERENCES public.redes_inalambricas(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.auditorias
    ADD CONSTRAINT auditorias_usuario_id_foreign FOREIGN KEY (usuario_id) REFERENCES public.usuarios(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.categorias_cable
    ADD CONSTRAINT categorias_cable_tipo_cable_id_foreign FOREIGN KEY (tipo_cable_id) REFERENCES public.tipos_cable(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.concesiones_dhcp
    ADD CONSTRAINT concesiones_dhcp_dispositivo_id_foreign FOREIGN KEY (dispositivo_id) REFERENCES public.dispositivos(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.concesiones_dhcp
    ADD CONSTRAINT concesiones_dhcp_servidor_id_foreign FOREIGN KEY (servidor_id) REFERENCES public.dispositivos(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.conexiones
    ADD CONSTRAINT conexiones_categoria_del_tipo FOREIGN KEY (categoria_cable_id, tipo_cable_id) REFERENCES public.categorias_cable(id, tipo_cable_id);

ALTER TABLE ONLY public.conexiones
    ADD CONSTRAINT conexiones_creado_por_foreign FOREIGN KEY (creado_por) REFERENCES public.usuarios(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.conexiones
    ADD CONSTRAINT conexiones_tipo_cable_id_foreign FOREIGN KEY (tipo_cable_id) REFERENCES public.tipos_cable(id);

ALTER TABLE ONLY public.configuraciones_router
    ADD CONSTRAINT configuraciones_router_dispositivo_id_foreign FOREIGN KEY (dispositivo_id) REFERENCES public.dispositivos(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.configuraciones_router
    ADD CONSTRAINT configuraciones_router_interfaz_wan_id_foreign FOREIGN KEY (interfaz_wan_id) REFERENCES public.interfaces(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.custodios
    ADD CONSTRAINT custodios_unidad_organizacional_id_foreign FOREIGN KEY (unidad_organizacional_id) REFERENCES public.unidades_organizacionales(id);

ALTER TABLE ONLY public.definiciones_atributo
    ADD CONSTRAINT definiciones_atributo_tipo_dispositivo_id_foreign FOREIGN KEY (tipo_dispositivo_id) REFERENCES public.tipos_dispositivo(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.diagramas
    ADD CONSTRAINT diagramas_actualizado_por_foreign FOREIGN KEY (actualizado_por) REFERENCES public.usuarios(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.diagramas
    ADD CONSTRAINT diagramas_ambiente_id_foreign FOREIGN KEY (ambiente_id) REFERENCES public.ambientes(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.dispositivos
    ADD CONSTRAINT dispositivos_ambiente_id_foreign FOREIGN KEY (ambiente_id) REFERENCES public.ambientes(id);

ALTER TABLE ONLY public.dispositivos
    ADD CONSTRAINT dispositivos_ap_referencia_id_foreign FOREIGN KEY (ap_referencia_id) REFERENCES public.dispositivos(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.dispositivos
    ADD CONSTRAINT dispositivos_creado_por_foreign FOREIGN KEY (creado_por) REFERENCES public.usuarios(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.dispositivos
    ADD CONSTRAINT dispositivos_custodio_id_foreign FOREIGN KEY (custodio_id) REFERENCES public.custodios(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.dispositivos
    ADD CONSTRAINT dispositivos_modelo_marca FOREIGN KEY (modelo_dispositivo_id, fabricante_id) REFERENCES public.modelos_dispositivo(id, fabricante_id) ON UPDATE CASCADE;

ALTER TABLE ONLY public.dispositivos
    ADD CONSTRAINT dispositivos_rack_id_foreign FOREIGN KEY (rack_id) REFERENCES public.dispositivos(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.edificios
    ADD CONSTRAINT edificios_sede_id_foreign FOREIGN KEY (sede_id) REFERENCES public.sedes(id);

ALTER TABLE ONLY public.enlaces_logicos
    ADD CONSTRAINT enlaces_logicos_conexion_id_foreign FOREIGN KEY (conexion_id) REFERENCES public.conexiones(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.enlaces_logicos
    ADD CONSTRAINT enlaces_logicos_interfaz_a_id_foreign FOREIGN KEY (interfaz_a_id) REFERENCES public.interfaces(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.enlaces_logicos
    ADD CONSTRAINT enlaces_logicos_interfaz_b_id_foreign FOREIGN KEY (interfaz_b_id) REFERENCES public.interfaces(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.enlaces_logicos
    ADD CONSTRAINT enlaces_logicos_tipo_cable_id_foreign FOREIGN KEY (tipo_cable_id) REFERENCES public.tipos_cable(id) ON DELETE RESTRICT;

ALTER TABLE ONLY public.eventos_dispositivo
    ADD CONSTRAINT eventos_dispositivo_ambiente_destino_id_foreign FOREIGN KEY (ambiente_destino_id) REFERENCES public.ambientes(id);

ALTER TABLE ONLY public.eventos_dispositivo
    ADD CONSTRAINT eventos_dispositivo_ambiente_origen_id_foreign FOREIGN KEY (ambiente_origen_id) REFERENCES public.ambientes(id);

ALTER TABLE ONLY public.eventos_dispositivo
    ADD CONSTRAINT eventos_dispositivo_custodio_anterior_id_foreign FOREIGN KEY (custodio_anterior_id) REFERENCES public.custodios(id);

ALTER TABLE ONLY public.eventos_dispositivo
    ADD CONSTRAINT eventos_dispositivo_custodio_nuevo_id_foreign FOREIGN KEY (custodio_nuevo_id) REFERENCES public.custodios(id);

ALTER TABLE ONLY public.eventos_dispositivo
    ADD CONSTRAINT eventos_dispositivo_dispositivo_id_foreign FOREIGN KEY (dispositivo_id) REFERENCES public.dispositivos(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.eventos_dispositivo
    ADD CONSTRAINT eventos_dispositivo_realizado_por_foreign FOREIGN KEY (realizado_por) REFERENCES public.usuarios(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.extremos_conexion
    ADD CONSTRAINT extremos_conexion_conexion_id_foreign FOREIGN KEY (conexion_id) REFERENCES public.conexiones(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.extremos_conexion
    ADD CONSTRAINT extremos_conexion_interfaz_id_foreign FOREIGN KEY (interfaz_id) REFERENCES public.interfaces(id);

ALTER TABLE ONLY public.interfaces
    ADD CONSTRAINT interfaces_agregacion_id_foreign FOREIGN KEY (agregacion_id) REFERENCES public.interfaces(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.interfaces
    ADD CONSTRAINT interfaces_dispositivo_id_foreign FOREIGN KEY (dispositivo_id) REFERENCES public.dispositivos(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.interfaces
    ADD CONSTRAINT interfaces_padre_id_foreign FOREIGN KEY (padre_id) REFERENCES public.interfaces(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.interfaces
    ADD CONSTRAINT interfaces_vlan_acceso_id_foreign FOREIGN KEY (vlan_acceso_id) REFERENCES public.vlans(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.interfaces
    ADD CONSTRAINT interfaces_vlan_id_foreign FOREIGN KEY (vlan_id) REFERENCES public.vlans(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.interfaces
    ADD CONSTRAINT interfaces_vlan_nativa_id_foreign FOREIGN KEY (vlan_nativa_id) REFERENCES public.vlans(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.interfaz_vlan
    ADD CONSTRAINT interfaz_vlan_interfaz_id_foreign FOREIGN KEY (interfaz_id) REFERENCES public.interfaces(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.interfaz_vlan
    ADD CONSTRAINT interfaz_vlan_vlan_id_foreign FOREIGN KEY (vlan_id) REFERENCES public.vlans(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.mantenimientos
    ADD CONSTRAINT mantenimientos_dispositivo_id_foreign FOREIGN KEY (dispositivo_id) REFERENCES public.dispositivos(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.mantenimientos
    ADD CONSTRAINT mantenimientos_responsable_id_foreign FOREIGN KEY (responsable_id) REFERENCES public.usuarios(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.modelos_dispositivo
    ADD CONSTRAINT modelos_dispositivo_creado_por_foreign FOREIGN KEY (creado_por) REFERENCES public.usuarios(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.modelos_dispositivo
    ADD CONSTRAINT modelos_dispositivo_fabricante_id_foreign FOREIGN KEY (fabricante_id) REFERENCES public.fabricantes(id);

ALTER TABLE ONLY public.modelos_dispositivo
    ADD CONSTRAINT modelos_dispositivo_tipo_dispositivo_id_foreign FOREIGN KEY (tipo_dispositivo_id) REFERENCES public.tipos_dispositivo(id);

ALTER TABLE ONLY public.permisos_excepcionales
    ADD CONSTRAINT permisos_excepcionales_otorgado_por_foreign FOREIGN KEY (otorgado_por) REFERENCES public.usuarios(id);

ALTER TABLE ONLY public.permisos_excepcionales
    ADD CONSTRAINT permisos_excepcionales_permiso_id_foreign FOREIGN KEY (permiso_id) REFERENCES public.permisos(id);

ALTER TABLE ONLY public.permisos_excepcionales
    ADD CONSTRAINT permisos_excepcionales_revocado_por_foreign FOREIGN KEY (revocado_por) REFERENCES public.usuarios(id);

ALTER TABLE ONLY public.permisos_excepcionales
    ADD CONSTRAINT permisos_excepcionales_usuario_id_foreign FOREIGN KEY (usuario_id) REFERENCES public.usuarios(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.pisos
    ADD CONSTRAINT pisos_edificio_id_foreign FOREIGN KEY (edificio_id) REFERENCES public.edificios(id);

ALTER TABLE ONLY public.plantillas_puerto
    ADD CONSTRAINT plantillas_puerto_modelo_dispositivo_id_foreign FOREIGN KEY (modelo_dispositivo_id) REFERENCES public.modelos_dispositivo(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.rangos_dhcp
    ADD CONSTRAINT rangos_dhcp_servidor_dispositivo_id_foreign FOREIGN KEY (servidor_dispositivo_id) REFERENCES public.dispositivos(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.rangos_dhcp
    ADD CONSTRAINT rangos_dhcp_subred_id_foreign FOREIGN KEY (subred_id) REFERENCES public.subredes(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.redes_inalambricas
    ADD CONSTRAINT redes_inalambricas_dispositivo_id_foreign FOREIGN KEY (dispositivo_id) REFERENCES public.dispositivos(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.redes_inalambricas
    ADD CONSTRAINT redes_inalambricas_vlan_id_foreign FOREIGN KEY (vlan_id) REFERENCES public.vlans(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.redes_vlan
    ADD CONSTRAINT redes_vlan_dispositivo_id_foreign FOREIGN KEY (dispositivo_id) REFERENCES public.dispositivos(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.redes_vlan
    ADD CONSTRAINT redes_vlan_vlan_id_foreign FOREIGN KEY (vlan_id) REFERENCES public.vlans(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.rol_permiso
    ADD CONSTRAINT rol_permiso_permiso_id_foreign FOREIGN KEY (permiso_id) REFERENCES public.permisos(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.rol_permiso
    ADD CONSTRAINT rol_permiso_rol_id_foreign FOREIGN KEY (rol_id) REFERENCES public.roles(id) ON DELETE CASCADE;

ALTER TABLE ONLY public.subredes
    ADD CONSTRAINT subredes_dominio_direccionamiento_id_foreign FOREIGN KEY (dominio_direccionamiento_id) REFERENCES public.dominios_direccionamiento(id);

ALTER TABLE ONLY public.subredes
    ADD CONSTRAINT subredes_vlan_del_dominio FOREIGN KEY (vlan_id, dominio_direccionamiento_id) REFERENCES public.vlans(id, dominio_direccionamiento_id);

ALTER TABLE ONLY public.tipos_dispositivo
    ADD CONSTRAINT tipos_dispositivo_categoria_dispositivo_id_foreign FOREIGN KEY (categoria_dispositivo_id) REFERENCES public.categorias_dispositivo(id);

ALTER TABLE ONLY public.unidades_organizacionales
    ADD CONSTRAINT unidades_organizacionales_padre_id_foreign FOREIGN KEY (padre_id) REFERENCES public.unidades_organizacionales(id) ON DELETE SET NULL;

ALTER TABLE ONLY public.vlans
    ADD CONSTRAINT vlans_dominio_direccionamiento_id_foreign FOREIGN KEY (dominio_direccionamiento_id) REFERENCES public.dominios_direccionamiento(id);
