<?php

namespace App\Modulos\Auditoria\Servicios;

/** Cómo se leen los registros de la auditoría: nombre de cada acción, elemento, campo y valor. */
final class CatalogoAuditoria
{
    public const ACCIONES = [
        'creado' => 'Creó', 'actualizado' => 'Modificó', 'eliminado' => 'Eliminó',
        'importacion' => 'Importó', 'exportacion' => 'Exportó',
        'inicio_sesion' => 'Inició sesión', 'cierre_sesion' => 'Cerró sesión', 'inicio_fallido' => 'Ingreso fallido', 'bloqueo_cuenta' => 'Cuenta bloqueada',
        'permisos_actualizados' => 'Cambió permisos', 'permiso_vencido' => 'Permiso vencido',
    ];

    /** Lo que no cambia datos: se consulta aparte de los cambios. */
    public const ACCESOS = ['inicio_sesion', 'cierre_sesion', 'inicio_fallido', 'bloqueo_cuenta', 'exportacion'];

    /** ?grupo → nombre */
    public const GRUPOS = ['cambios' => 'Cambios', 'accesos' => 'Accesos y exportaciones'];

    public const MODULOS = [
        'dispositivos' => 'Dispositivos', 'conexiones' => 'Conexiones', 'red' => 'Red, Wi-Fi y VLAN', 'infraestructura' => 'Sedes y ambientes',
        'organizacion' => 'Unidades y custodios', 'catalogo' => 'Catálogos', 'seguridad' => 'Usuarios y sesiones',
    ];

    /** Tipo guardado → nombre, módulo y consulta que da el nombre de cada elemento. */
    public const TIPOS = [
        'dispositivo' => ['Dispositivo', 'dispositivos', 'select id, nombre from dispositivos'],
        'mantenimiento' => ['Mantenimiento', 'dispositivos', 'select x.id, d.nombre from mantenimientos x join dispositivos d on d.id = x.dispositivo_id'],
        'adjunto' => ['Archivo', 'dispositivos', 'select id, nombre_original as nombre from adjuntos'],
        'interfaz' => ['Puerto', 'conexiones', "select x.id, x.nombre || ' de ' || d.nombre as nombre from interfaces x join dispositivos d on d.id = x.dispositivo_id"],
        'conexion' => ['Cable', 'conexiones', "select x.conexion_id as id, string_agg(d.nombre || ' ' || i.nombre, ' ↔ ' order by x.extremo) as nombre from extremos_conexion x
            join interfaces i on i.id = x.interfaz_id join dispositivos d on d.id = i.dispositivo_id group by x.conexion_id"],
        'enlace_logico' => ['Enlace lógico', 'conexiones', "select x.id, a.nombre || ' ↔ ' || b.nombre as nombre from enlaces_logicos x
            join interfaces ia on ia.id = x.interfaz_a_id join dispositivos a on a.id = ia.dispositivo_id
            join interfaces ib on ib.id = x.interfaz_b_id join dispositivos b on b.id = ib.dispositivo_id"],
        'configuracion_router' => ['Red del router', 'red', 'select x.id, d.nombre from configuraciones_router x join dispositivos d on d.id = x.dispositivo_id'],
        'red_vlan' => ['Red de VLAN', 'red', "select x.id, 'VLAN ' || v.numero || ' en ' || d.nombre as nombre from redes_vlan x
            join vlans v on v.id = x.vlan_id join dispositivos d on d.id = x.dispositivo_id"],
        'red_inalambrica' => ['Red Wi-Fi', 'red', "select x.id, x.ssid || ' de ' || d.nombre as nombre from redes_inalambricas x join dispositivos d on d.id = x.dispositivo_id"],
        'asociacion_inalambrica' => ['Conexión Wi-Fi', 'red', "select x.id, d.nombre || ' a ' || r.ssid as nombre from asociaciones_inalambricas x
            join dispositivos d on d.id = x.dispositivo_id join redes_inalambricas r on r.id = x.red_inalambrica_id"],
        'concesion_dhcp' => ['IP por DHCP', 'red', "select x.id, x.direccion || ' para ' || d.nombre as nombre from concesiones_dhcp x join dispositivos d on d.id = x.dispositivo_id"],
        'vlan' => ['VLAN', 'red', "select id, numero || ' ' || nombre as nombre from vlans"],
        'subred' => ['Subred', 'red', 'select id, red::text as nombre from subredes'],
        'rango_dhcp' => ['Rango DHCP', 'red', "select id, host(ip_inicio) || ' – ' || host(ip_fin) as nombre from rangos_dhcp"],
        'asignacion_ip' => ['Dirección IP', 'red', 'select id, host(direccion) as nombre from asignaciones_ip'],
        'dominio_direccionamiento' => ['Dominio de red', 'red', 'select id, nombre from dominios_direccionamiento'],
        'sede' => ['Sede', 'infraestructura', 'select id, nombre from sedes'],
        'edificio' => ['Edificio', 'infraestructura', 'select id, nombre from edificios'],
        'piso' => ['Piso', 'infraestructura', "select x.id, x.nombre || ' · ' || e.nombre as nombre from pisos x join edificios e on e.id = x.edificio_id"],
        'ambiente' => ['Ambiente', 'infraestructura', "select x.id, x.nombre || ' · ' || p.nombre || ' · ' || e.nombre as nombre from ambientes x
            join pisos p on p.id = x.piso_id join edificios e on e.id = p.edificio_id"],
        'tipo_ambiente' => ['Tipo de ambiente', 'infraestructura', 'select id, nombre from tipos_ambiente'],
        'unidad_organizacional' => ['Unidad', 'organizacion', 'select id, nombre from unidades_organizacionales'],
        'custodio' => ['Custodio', 'organizacion', 'select id, nombre_completo as nombre from custodios'],
        'categoria_dispositivo' => ['Categoría', 'catalogo', 'select id, nombre from categorias_dispositivo'],
        'tipo_dispositivo' => ['Tipo de equipo', 'catalogo', 'select id, nombre from tipos_dispositivo'],
        'definicion_atributo' => ['Atributo', 'catalogo', "select x.id, x.etiqueta || ' de ' || t.nombre as nombre from definiciones_atributo x join tipos_dispositivo t on t.id = x.tipo_dispositivo_id"],
        'fabricante' => ['Marca', 'catalogo', 'select id, nombre from fabricantes'],
        'modelo_dispositivo' => ['Modelo', 'catalogo', "select x.id, f.nombre || ' ' || x.nombre as nombre from modelos_dispositivo x join fabricantes f on f.id = x.fabricante_id"],
        'plantilla_puerto' => ['Puerto del modelo', 'catalogo', "select x.id, x.nombre || ' de ' || m.nombre as nombre from plantillas_puerto x join modelos_dispositivo m on m.id = x.modelo_dispositivo_id"],
        'convencion_nombre' => ['Nomenclatura', 'catalogo', "select id, 'Nombre de ' || replace(objetivo, '_', ' ') as nombre from convenciones_nombre"],
        'tipo_cable' => ['Tipo de cable', 'catalogo', 'select id, nombre from tipos_cable'],
        'categoria_cable' => ['Categoría de cable', 'catalogo', 'select id, nombre from categorias_cable'],
        'usuario' => ['Usuario', 'seguridad', 'select id, nombre from usuarios'],
        'rol' => ['Rol', 'seguridad', 'select id, nombre from roles'],
        'permiso' => ['Permiso', 'seguridad', 'select id, nombre from permisos'],
        'asignacion_rol' => ['Rol asignado', 'seguridad', "select x.id, r.nombre || ' a ' || u.nombre as nombre from asignaciones_rol x
            join roles r on r.id = x.rol_id join usuarios u on u.id = x.usuario_id"],
        'permiso_excepcional' => ['Permiso excepcional', 'seguridad', "select x.id, p.nombre || ' a ' || u.nombre as nombre from permisos_excepcionales x
            join permisos p on p.id = x.permiso_id join usuarios u on u.id = x.usuario_id"],
    ];

    /** Campo que guarda el id de otro elemento → su tipo. */
    public const REFERENCIAS = [
        'ambiente_id' => 'ambiente', 'piso_id' => 'piso', 'edificio_id' => 'edificio', 'sede_id' => 'sede',
        'tipo_ambiente_id' => 'tipo_ambiente', 'unidad_organizacional_id' => 'unidad_organizacional',
        'custodio_id' => 'custodio', 'fabricante_id' => 'fabricante', 'modelo_dispositivo_id' => 'modelo_dispositivo',
        'tipo_dispositivo_id' => 'tipo_dispositivo', 'categoria_dispositivo_id' => 'categoria_dispositivo',
        'dispositivo_id' => 'dispositivo', 'rack_id' => 'dispositivo', 'servidor_id' => 'dispositivo',
        'servidor_dispositivo_id' => 'dispositivo', 'ap_referencia_id' => 'dispositivo',
        'interfaz_id' => 'interfaz', 'interfaz_a_id' => 'interfaz', 'interfaz_b_id' => 'interfaz', 'interfaz_wan_id' => 'interfaz', 'agregacion_id' => 'interfaz',
        'conexion_id' => 'conexion', 'tipo_cable_id' => 'tipo_cable', 'categoria_cable_id' => 'categoria_cable',
        'vlan_id' => 'vlan', 'vlan_acceso_id' => 'vlan', 'vlan_nativa_id' => 'vlan', 'subred_id' => 'subred', 'red_inalambrica_id' => 'red_inalambrica',
        'dominio_direccionamiento_id' => 'dominio_direccionamiento', 'rol_id' => 'rol', 'permiso_id' => 'permiso',
        'usuario_id' => 'usuario', 'creado_por' => 'usuario', 'conectado_por' => 'usuario', 'subido_por' => 'usuario',
        'otorgado_por' => 'usuario', 'revocado_por' => 'usuario', 'responsable_id' => 'usuario',
    ];

    public const CAMPOS = [
        'ambiente_id' => 'Ambiente', 'tipo_ambiente_id' => 'Tipo de ambiente', 'unidad_organizacional_id' => 'Unidad', 'padre_id' => 'Depende de',
        'fabricante_id' => 'Marca', 'modelo_dispositivo_id' => 'Modelo', 'tipo_dispositivo_id' => 'Tipo', 'categoria_dispositivo_id' => 'Categoría',
        'rack_id' => 'Rack', 'posicion_rack_u' => 'Posición en el rack (U)', 'unidades_rack' => 'Alto (U)', 'capacidad_rack_u' => 'Capacidad (U)',
        'codigo' => 'Código', 'codigo_interno' => 'Código interno', 'codigo_patrimonial' => 'Código patrimonial', 'numero_serie' => 'N.º de serie', 'direccion_mac' => 'MAC',
        'nombre_stack' => 'Stack', 'atributos' => 'Atributos', 'fecha_adquisicion' => 'Adquirido', 'garantia_hasta' => 'Garantía hasta', 'referencia_baja' => 'Documento de baja',
        'direccion_ip' => 'IP', 'modo_ip' => 'Modo de IP', 'prefijo_ip' => 'Prefijo', 'puerta_enlace_ip' => 'Puerta de enlace', 'dns_ip' => 'DNS', 'ip_fabrica' => 'IP de fábrica',
        'modo_ipv6' => 'Modo de IPv6', 'direccion_ipv6' => 'IPv6', 'prefijo_ipv6' => 'Prefijo IPv6', 'puerta_enlace_ipv6' => 'Puerta de enlace IPv6', 'red_ipv6' => 'Red IPv6',
        'ip_lan' => 'IP del router', 'prefijo_lan' => 'Prefijo', 'dhcp_activo' => 'DHCP activo', 'dhcp_inicio' => 'Inicio del DHCP', 'dhcp_fin' => 'Fin del DHCP', 'dns' => 'DNS',
        'salida_internet' => 'Salida a internet', 'interfaz_wan_id' => 'Puerto WAN', 'interfaz_id' => 'Puerto', 'interfaz_a_id' => 'Extremo A', 'interfaz_b_id' => 'Extremo B',
        'servidor_id' => 'Entregada por', 'servidor_dispositivo_id' => 'Servidor', 'ap_referencia_id' => 'AP de referencia', 'dispositivo_id' => 'Equipo', 'direccion' => 'Dirección',
        'ssid' => 'Nombre de la red', 'vlan_acceso_id' => 'VLAN del puerto', 'vlan_nativa_id' => 'VLAN nativa', 'vlan_id' => 'VLAN', 'modo_puerto' => 'Modo del puerto',
        'subred_id' => 'Subred', 'ip_inicio' => 'Desde', 'ip_fin' => 'Hasta', 'dominio_direccionamiento_id' => 'Dominio', 'por_defecto' => 'Predeterminado',
        'puerta_enlace' => 'Puerta de enlace', 'numero' => 'Número', 'descripcion' => 'Descripción', 'tipo_cable_id' => 'Tipo de cable',
        'categoria_cable_id' => 'Categoría del cable', 'conexion_id' => 'Cable', 'longitud_m' => 'Longitud (m)', 'es_cruzado' => 'Cruzado',
        'inicio_en' => 'Conectado', 'fin_en' => 'Desconectado', 'motivo_fin' => 'Motivo', 'red_inalambrica_id' => 'Red Wi-Fi',
        'posicion' => 'Posición', 'tiene_caras' => 'Frente y parte posterior', 'es_gestion' => 'De gestión', 'tipo_logico' => 'Tipo lógico', 'agregacion_id' => 'Agregación',
        'es_area_comun' => 'Área común', 'es_tecnico' => 'Cuarto técnico', 'es_tecnico_principal' => 'Cuarto técnico principal', 'dado_de_baja_en' => 'Dado de baja',
        'plano_x' => 'Posición X en el plano', 'plano_y' => 'Posición Y en el plano', 'plano_ancho' => 'Ancho en el plano', 'plano_alto' => 'Alto en el plano',
        'plano_fondo_x' => 'Posición X del fondo', 'plano_fondo_y' => 'Posición Y del fondo', 'plano_fondo_ancho' => 'Ancho del fondo', 'plano_dibujo_version' => 'Versión del dibujo del plano',
        'es_pasivo' => 'Elemento pasivo', 'es_rack' => 'Es rack', 'prefijo_nombre' => 'Prefijo del nombre', 'tipo_dato' => 'Tipo de dato', 'estado_revision' => 'Revisión', 'patron' => 'Patrón',
        'nombre_original' => 'Archivo', 'tipo_mime' => 'Formato', 'tamano_bytes' => 'Tamaño (bytes)', 'adjuntable_tipo' => 'Adjunto a', 'tipo_ejecutor' => 'Realizado por',
        'fecha_inicio' => 'Inicio', 'fecha_fin' => 'Fin', 'responsable_id' => 'Responsable', 'creado_por' => 'Registrado por', 'conectado_por' => 'Conectado por', 'subido_por' => 'Subido por',
        'password' => 'Contraseña', 'debe_cambiar_password' => 'Debe cambiar la contraseña', 'bloqueado_hasta' => 'Bloqueada hasta',
        'rol_id' => 'Rol', 'permiso_id' => 'Permiso', 'ambito_tipo' => 'Nivel del ámbito', 'ambito_id' => 'Ámbito', 'es_sistema' => 'Rol del sistema',
        'inicia_en' => 'Desde', 'finaliza_en' => 'Hasta', 'otorgado_por' => 'Otorgado por', 'revocado_en' => 'Revocado', 'revocado_por' => 'Revocado por',
        'motivo_revocacion' => 'Motivo de la revocación',
        'lugares_existentes' => 'Lugares que ya existían', 'dispositivos_nuevos' => 'Equipos nuevos', 'por_ubicar' => 'Equipos por ubicar', 'conflictos' => 'Equipos que ya existían', 'actualizados' => 'Equipos actualizados',
    ];

    /** No dicen nada a quien revisa. */
    public const SIN_MOSTRAR = ['id', 'ruta', 'plano_fondo_ruta', 'adjuntable_id', 'plano_version', 'errores'];

    public const VALORES = [
        'estado' => ['en_almacen' => 'En almacén', 'en_uso' => 'En uso', 'en_mantenimiento' => 'En mantenimiento', 'averiado' => 'Averiado', 'dado_de_baja' => 'Dado de baja'],
        'modo_ip' => ['dhcp' => 'Automática (DHCP)', 'estatica' => 'Manual'],
        'modo' => ['estatica' => 'Estática', 'reservada' => 'Reservada', 'dinamica' => 'Dinámica'],
        'modo_ipv6' => ['ninguna' => 'Sin IPv6', 'auto' => 'Automática', 'manual' => 'Manual'],
        'modo_puerto' => ['acceso' => 'Acceso', 'troncal' => 'Troncal'],
        'seguridad' => ['abierta' => 'Abierta', 'wpa2' => 'WPA2', 'wpa3' => 'WPA3'],
        'estado_revision' => ['aprobado' => 'Aprobado', 'por_revisar' => 'Por revisar'],
        'ambito_tipo' => ['institucion' => 'Toda la institución', 'sede' => 'Sede', 'edificio' => 'Edificio', 'piso' => 'Piso', 'ambiente' => 'Ambiente'],
        'adjuntable_tipo' => ['dispositivo' => 'Dispositivo', 'mantenimiento' => 'Mantenimiento'],
        'tipo_ejecutor' => ['interno' => 'Personal propio', 'externo' => 'Proveedor externo'],
        'formato' => ['xlsx' => 'Excel', 'csv' => 'CSV', 'pdf' => 'PDF', 'html' => 'Impresión'],
        'motivo' => ['credenciales_invalidas' => 'Usuario o contraseña incorrectos', 'cuenta_bloqueada' => 'La cuenta estaba bloqueada', 'usuario_inactivo' => 'La cuenta está desactivada'],
    ];

    /** Solo el día: no se pasan a la hora de Bolivia. */
    public const DIAS = ['fecha_adquisicion', 'garantia_hasta', 'fecha_inicio', 'fecha_fin'];
}
