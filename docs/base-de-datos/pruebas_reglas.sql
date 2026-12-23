\set ON_ERROR_STOP 1
-- Datos base
INSERT INTO usuarios (nombre, usuario, password) VALUES ('Admin','admin','x'),('Tecnico','tec','x');
INSERT INTO sedes (nombre,codigo) VALUES ('Campus central','CC');
INSERT INTO edificios (sede_id,nombre,codigo) VALUES (1,'Edificio A','A');
INSERT INTO pisos (edificio_id,nombre,nivel) VALUES (1,'Piso 1',1);
INSERT INTO tipos_ambiente (nombre,es_tecnico) VALUES ('Oficina',false),('Areas comunes',false),('Cuarto de telecomunicaciones',true);
INSERT INTO ambientes (piso_id,tipo_ambiente_id,nombre,es_area_comun) VALUES (1,2,'Áreas comunes',true),(1,1,'Laboratorio 3',false),(1,3,'Rack de piso',false);
INSERT INTO categorias_dispositivo (nombre) VALUES ('Redes'),('Infraestructura física'),('Equipos informáticos');
INSERT INTO tipos_dispositivo (categoria_dispositivo_id,nombre,icono,es_pasivo,es_rack) VALUES (1,'Switch','switch',false,false),(2,'Patch panel','patch',true,false),(2,'Rack','rack',false,true),(3,'PC','pc',false,false);
INSERT INTO fabricantes (nombre) VALUES ('Cisco'),('Genérico');
INSERT INTO modelos_dispositivo (tipo_dispositivo_id,fabricante_id,nombre,unidades_rack) VALUES (1,1,'C2960-24',1),(2,2,'PP-24',1),(3,2,'Rack 42U',null),(4,2,'PC escritorio',null);
INSERT INTO dispositivos (codigo_interno,nombre,modelo_dispositivo_id,fabricante_id,ambiente_id,capacidad_rack_u,estado) VALUES ('EQ-000001','RACK-A-P1',3,2,3,42,'en_uso');
INSERT INTO dispositivos (codigo_interno,nombre,modelo_dispositivo_id,fabricante_id,ambiente_id,rack_id,posicion_rack_u,unidades_rack,numero_serie,estado) VALUES ('EQ-000002','SW-A-P1-01',1,1,3,1,10,1,'FOC123','en_uso'),('EQ-000003','PP-A-P1-01',2,2,3,1,11,1,null,'en_uso');
INSERT INTO dispositivos (codigo_interno,nombre,modelo_dispositivo_id,fabricante_id,ambiente_id,estado) VALUES ('EQ-000004','PC-A-LAB3-01',4,2,2,'en_uso');
INSERT INTO interfaces (dispositivo_id,nombre,clase,medio,posicion,tiene_caras) VALUES (2,'Gi0/1','fisica','cobre',1,false),(3,'P1','fisica','cobre',1,true),(4,'NIC','fisica','cobre',1,false),(2,'Gi0/2','fisica','cobre',2,false);
INSERT INTO tipos_cable (nombre,medio) VALUES ('UTP','cobre');
-- Conexión válida: PC -> cara frontal del patch panel; switch -> cara posterior
INSERT INTO conexiones (tipo_cable_id,tramo) VALUES (1,'parcheo'),(1,'horizontal');
INSERT INTO extremos_conexion (conexion_id,interfaz_id,cara,extremo) VALUES (1,3,'unica','a'),(1,2,'frontal','b'),(2,1,'unica','a'),(2,2,'posterior','b');
INSERT INTO dominios_direccionamiento (nombre,por_defecto) VALUES ('Institucional',true),('Subsede Caranavi',false);
INSERT INTO vlans (dominio_direccionamiento_id,numero,nombre,color) VALUES (1,10,'Laboratorios','azul');
INSERT INTO subredes (dominio_direccionamiento_id,vlan_id,red,puerta_enlace) VALUES (1,1,'192.168.10.0/24','192.168.10.1');
INSERT INTO subredes (dominio_direccionamiento_id,red) VALUES (2,'192.168.10.0/24');
INSERT INTO asignaciones_ip (interfaz_id,subred_id,direccion,modo) VALUES (3,1,'192.168.10.20','estatica');
-- Datos base para las correcciones C-01 a C-07
INSERT INTO roles (nombre) VALUES ('Administrador');
INSERT INTO asignaciones_rol (usuario_id,rol_id,ambito_tipo,ambito_id) VALUES (1,1,'institucion',NULL),(2,1,'edificio',1);
INSERT INTO tipos_cable (nombre,medio) VALUES ('Fibra multimodo','fibra');
INSERT INTO categorias_cable (tipo_cable_id,nombre) VALUES (1,'Cat6'),(2,'OM3');
INSERT INTO vlans (dominio_direccionamiento_id,numero,nombre,color) VALUES (2,20,'Caranavi','azul');
\set ON_ERROR_STOP 0
\echo '--- Intentos que DEBEN fallar ---'
\echo 'RN-05 segundo cable en la misma cara:'
INSERT INTO conexiones (tipo_cable_id) VALUES (1);
INSERT INTO extremos_conexion (conexion_id,interfaz_id,cara,extremo) VALUES (3,2,'frontal','a');
\echo 'RN-05 segundo cable en puerto de equipo activo:'
INSERT INTO extremos_conexion (conexion_id,interfaz_id,cara,extremo) VALUES (3,3,'unica','a');
\echo 'RN-12 equipo superpuesto en el rack (posicion 10):'
INSERT INTO dispositivos (codigo_interno,nombre,modelo_dispositivo_id,fabricante_id,ambiente_id,rack_id,posicion_rack_u,unidades_rack) VALUES ('EQ-000009','SW-X',1,1,3,1,10,2);
\echo 'RN-41 serie repetida en la misma marca:'
INSERT INTO dispositivos (codigo_interno,nombre,modelo_dispositivo_id,fabricante_id,ambiente_id,numero_serie) VALUES ('EQ-000010','SW-Y',1,1,3,'FOC123');
\echo 'RN-42 nombre repetido:'
INSERT INTO dispositivos (codigo_interno,nombre,modelo_dispositivo_id,fabricante_id,ambiente_id) VALUES ('EQ-000011','SW-A-P1-01',1,1,3);
\echo 'RN-35 subred superpuesta en el mismo dominio:'
INSERT INTO subredes (dominio_direccionamiento_id,red) VALUES (1,'192.168.10.128/25');
\echo 'RN-09 puerta de enlace fuera de la red:'
INSERT INTO subredes (dominio_direccionamiento_id,red,puerta_enlace) VALUES (1,'10.0.0.0/24','10.0.1.1');
\echo 'RN-08 IP duplicada en el dominio:'
INSERT INTO asignaciones_ip (interfaz_id,subred_id,direccion,modo) VALUES (1,1,'192.168.10.20','estatica');
\echo 'RN-08 IP fuera de su subred:'
INSERT INTO asignaciones_ip (interfaz_id,subred_id,direccion,modo) VALUES (1,1,'10.9.9.9','estatica');
\echo 'RN-30 asignacion dinamica con direccion:'
INSERT INTO asignaciones_ip (interfaz_id,subred_id,direccion,modo) VALUES (1,1,'192.168.10.50','dinamica');
\echo 'RN-40 segunda area comun en el piso:'
INSERT INTO ambientes (piso_id,tipo_ambiente_id,nombre,es_area_comun) VALUES (1,2,'Otra area comun',true);
\echo 'RN-22 ambiente con nombre repetido en el piso:'
INSERT INTO ambientes (piso_id,tipo_ambiente_id,nombre) VALUES (1,1,'Laboratorio 3');
\echo 'RN-14 permiso excepcional de 45 dias:'
INSERT INTO permisos (codigo,nombre,modulo) VALUES ('conexiones.editar','Editar conexiones','topologia');
INSERT INTO permisos_excepcionales (usuario_id,permiso_id,ambito_tipo,ambito_id,inicia_en,finaliza_en,motivo,otorgado_por) VALUES (2,1,'edificio',1,now(),now()+interval '45 days','x',1);
\echo 'RN-14 permiso a si mismo:'
INSERT INTO permisos_excepcionales (usuario_id,permiso_id,ambito_tipo,ambito_id,inicia_en,finaliza_en,motivo,otorgado_por) VALUES (1,1,'edificio',1,now(),now()+interval '5 days','x',1);
\echo 'VLAN 5000:'
INSERT INTO vlans (dominio_direccionamiento_id,numero,nombre,color) VALUES (1,5000,'x','azul');
\echo 'RN-29 puerto en acceso sin VLAN:'
UPDATE interfaces SET modo_puerto='acceso' WHERE id=4;
\echo 'Estado invalido:'
UPDATE dispositivos SET estado='prestado' WHERE id=4;
\echo 'RNF-04 modificar auditoria (debe quedar igual):'
INSERT INTO auditorias (usuario_id,evento) VALUES (1,'inicio_sesion');
UPDATE auditorias SET evento='alterado';
DELETE FROM auditorias;
SELECT evento AS auditoria_sigue_intacta FROM auditorias;
\echo 'C-01 dispositivo con marca distinta a la de su modelo:'
INSERT INTO dispositivos (codigo_interno,nombre,modelo_dispositivo_id,fabricante_id,ambiente_id) VALUES ('EQ-000020','SW-Z',1,2,3);
\echo 'C-02 categoria de otro tipo de cable (UTP con OM3):'
INSERT INTO conexiones (tipo_cable_id,categoria_cable_id) VALUES (1,2);
\echo 'C-03 subred con VLAN de otro dominio:'
INSERT INTO subredes (dominio_direccionamiento_id,vlan_id,red) VALUES (1,2,'172.16.0.0/24');
\echo 'C-04 rol repetido en el ambito institucion:'
INSERT INTO asignaciones_rol (usuario_id,rol_id,ambito_tipo,ambito_id) VALUES (1,1,'institucion',NULL);
\echo 'C-04 ambito sede sin ambito_id:'
INSERT INTO asignaciones_rol (usuario_id,rol_id,ambito_tipo,ambito_id) VALUES (2,1,'sede',NULL);
\echo 'C-04 ambito institucion con ambito_id:'
INSERT INTO asignaciones_rol (usuario_id,rol_id,ambito_tipo,ambito_id) VALUES (2,1,'institucion',1);
\echo 'C-04 permiso excepcional institucion con ambito_id:'
INSERT INTO permisos_excepcionales (usuario_id,permiso_id,ambito_tipo,ambito_id,inicia_en,finaliza_en,motivo,otorgado_por) VALUES (2,1,'institucion',1,now(),now()+interval '5 days','x',1);
\echo 'C-05 mantenimiento con fecha de fin anterior al inicio:'
INSERT INTO mantenimientos (dispositivo_id,tipo,tipo_ejecutor,fecha_inicio,fecha_fin,descripcion) VALUES (4,'correctivo','interno','2026-12-10','2026-12-01','x');
\echo 'C-05 mantenimiento externo sin proveedor:'
INSERT INTO mantenimientos (dispositivo_id,tipo,tipo_ejecutor,fecha_inicio,descripcion) VALUES (4,'preventivo','externo','2026-12-10','x');
\echo 'C-06 rango DHCP fuera de su subred:'
INSERT INTO rangos_dhcp (subred_id,ip_inicio,ip_fin) VALUES (1,'192.168.20.10','192.168.20.50');
\echo 'C-07 extremo distinto de a o b:'
INSERT INTO extremos_conexion (conexion_id,interfaz_id,cara,extremo) VALUES (3,4,'unica','c');
\echo '--- Casos que DEBEN funcionar ---'
\echo 'Misma subred en otro dominio (ya insertada) y misma IP en otro dominio:'
INSERT INTO asignaciones_ip (interfaz_id,subred_id,direccion,modo) VALUES (1,2,'192.168.10.20','estatica');
\echo 'Desconectar y reconectar el mismo puerto (historial RN-31):'
UPDATE extremos_conexion SET activo=false WHERE conexion_id=1; UPDATE conexiones SET fin_en=now() WHERE id=1;
INSERT INTO conexiones (tipo_cable_id) VALUES (1);
INSERT INTO extremos_conexion (conexion_id,interfaz_id,cara,extremo) VALUES ((SELECT max(id) FROM conexiones),3,'unica','a');
SELECT count(*) AS extremos_historicos_de_la_pc FROM extremos_conexion WHERE interfaz_id=3;
\echo 'Asignacion dinamica sin direccion:'
INSERT INTO asignaciones_ip (interfaz_id,subred_id,modo) VALUES (4,1,'dinamica');
\echo 'C-01 a C-07: casos validos'
INSERT INTO conexiones (tipo_cable_id,categoria_cable_id) VALUES (1,1),(2,NULL);
INSERT INTO subredes (dominio_direccionamiento_id,vlan_id,red) VALUES (2,2,'172.16.0.0/24');
INSERT INTO asignaciones_rol (usuario_id,rol_id,ambito_tipo,ambito_id) VALUES (2,1,'institucion',NULL);
INSERT INTO mantenimientos (dispositivo_id,tipo,tipo_ejecutor,proveedor,fecha_inicio,fecha_fin,descripcion) VALUES (4,'preventivo','externo','Proveedor S.R.L.','2026-12-01','2026-12-02','x');
INSERT INTO rangos_dhcp (subred_id,ip_inicio,ip_fin) VALUES (1,'192.168.10.100','192.168.10.200');
SELECT 'casos validos C-01 a C-07 registrados' AS resultado;
