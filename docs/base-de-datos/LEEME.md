# Base de datos de NAUTIC

La base se crea con las migraciones de `backend/database/migrations/` (`php artisan migrate`). Requiere PostgreSQL con la extensión `btree_gist`, que la migración crea.

## Contenido

- `esquema.sql`: el esquema completo en SQL, como referencia. Se genera con `pg_dump --schema-only`.
- `pruebas_reglas.sql`: datos de ejemplo e intentos de violar cada regla, para ejecutar en una base **vacía** creada con el esquema. Los errores que muestra son los esperados.

## Reglas que hace cumplir la base de datos

| Regla | Mecanismo |
|---|---|
| RN-05 un cable por puerto (o por cara en elementos pasivos) | Índice único parcial `extremos_conexion_cara_activa` |
| RN-08 IP sin duplicados y dentro de su subred | Índice único parcial + disparador `tg_ip_en_subred` |
| RN-09 puerta de enlace dentro de la red | CHECK `subredes_puerta_en_red` |
| RN-12 sin superposición en el rack | EXCLUDE `dispositivos_rack_sin_superposicion` |
| RN-14 permiso excepcional de 30 días como máximo, no a sí mismo | CHECK en `permisos_excepcionales` |
| RN-22 / RN-40 nombres de ambiente y un área común por piso | Únicos en `ambientes` |
| RN-29 VLAN obligatoria según el modo del puerto | CHECK en `interfaces` |
| RN-30 IP dinámica sin dirección | CHECK en `asignaciones_ip` |
| Reserva de IP: sin puerto y con su motivo | CHECK `asignaciones_ip_reserva_con_motivo` e índice único de reservas |
| RN-35 subredes sin superposición por dominio | EXCLUDE `subredes_sin_superposicion` |
| RN-41 / RN-42 serie por marca, MAC y nombre únicos | Índices únicos en `dispositivos` |
| RN-48 VLAN única por dominio y entre 1 y 4094 | Único + CHECK en `vlans` |
| RNF-04 auditoría inalterable | Reglas que anulan UPDATE y DELETE en `auditorias` |
| C-01 la marca del dispositivo es la de su modelo | FK compuesta `dispositivos_modelo_marca` |
| C-02 la categoría de cable pertenece al tipo de cable | FK compuesta `conexiones_categoria_del_tipo` |
| C-03 la VLAN de una subred es del mismo dominio | FK compuesta `subredes_vlan_del_dominio` |
| C-04 ámbito institución sin `ambito_id` y sin asignaciones repetidas | CHECK en `asignaciones_rol` y `permisos_excepcionales` + índice único parcial `asignaciones_rol_institucion_unica` |
| C-05 fechas de mantenimiento y proveedor si es externo | CHECK en `mantenimientos` |
| C-06 rango DHCP dentro de su subred | Disparador `tg_rango_en_subred` |
| C-07 extremo de conexión `a` o `b` | `char(1)` con CHECK en `extremos_conexion` |

Las demás reglas (transiciones de estado, permisos por ámbito, ambiente técnico principal por edificio, etc.) se aplican en la capa de servicios de Laravel.
