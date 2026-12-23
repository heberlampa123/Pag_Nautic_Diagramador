# NAUTIC

**Nodos y Activos de la UTIC** · Sistema web de gestión de dispositivos y topologías de red de la Universidad Pública de El Alto (UPEA).

Aplicación web para el inventario de equipos de red, los planos de los edificios y su topología física y lógica.

Este documento es la **guía de despliegue en producción** para el personal del CPD. Todo lo necesario está en la carpeta `despliegue/`.

1. [Qué se instala](#1-qué-se-instala)
2. [Requisitos](#2-requisitos)
3. [Instalación](#3-instalación)
4. [Comprobar que funciona](#4-comprobar-que-funciona)
5. [HTTPS](#5-https)
6. [Actualizar a una versión nueva](#6-actualizar-a-una-versión-nueva)
7. [Operación diaria](#7-operación-diaria)
8. [Problemas frecuentes](#8-problemas-frecuentes)
9. [Sin Docker](#9-sin-docker)

## 1. Qué se instala

El sistema corre en tres contenedores de Docker:

| Servicio | Función |
|---|---|
| `app` | Apache y PHP 8.5: entrega la página web y la API en el mismo dominio |
| `programador` | Tareas programadas (vencimiento de permisos excepcionales) |
| `pgsql` | PostgreSQL 18, sin puertos abiertos hacia afuera |

Los datos quedan en dos volúmenes de Docker: `nautic_datos` (base) y `nautic_archivos` (fotos, planos y adjuntos).

## 2. Requisitos

| Requisito | Detalle |
|---|---|
| Sistema operativo | Linux de 64 bits |
| Programas | Docker Engine y el complemento Docker Compose (`docker compose version` debe responder) |
| Equipo recomendado | 2 núcleos, 4 GB de RAM y 20 GB libres |
| Internet | Al construir la imagen: Docker Hub, npm, Packagist, GitHub y los repositorios de Debian. Después no la necesita |
| Dominio | Un nombre o una IP fija que apunte al servidor |
| Puerto | 80, u otro que se elija en `PUERTO` |

Los comandos se ejecutan con un usuario que pueda usar Docker (o con `sudo`).

## 3. Instalación

**3.1. Copiar el programa** al servidor, por ejemplo en `/opt/nautic`, y entrar a la carpeta de despliegue:

```bash
sudo mkdir -p /opt/nautic && sudo chown "$USER" /opt/nautic
unzip nautic.zip -d /opt/nautic
cd /opt/nautic/despliegue
```

**3.2. Crear la configuración:**

```bash
cp .env.example .env
chmod 600 .env
echo "base64:$(openssl rand -base64 32)"   # genera el valor de APP_KEY
openssl rand -hex 24                       # genera el valor de DB_PASSWORD
nano .env
```

Completar en `.env`:

| Variable | Valor |
|---|---|
| `APP_URL` | Dirección exacta con la que entran los usuarios, sin barra final. Si el puerto no es el 80, incluirlo: `http://10.0.0.5:8080`. Desde otra dirección no se podrá iniciar sesión |
| `APP_KEY` | El primer valor generado, completo, con `base64:`. Guardarlo en un lugar seguro: cifra las claves Wi-Fi, y sin él no se pueden leer al restaurar en otro servidor. No cambiarlo después |
| `DB_PASSWORD` | El segundo valor generado. Se define antes del primer arranque: cambiarlo después en `.env` no lo cambia en la base |
| `PUERTO` | Puerto del servidor (80 si no se indica) |
| `SESSION_SECURE_COOKIE` | `false` con HTTP, `true` con HTTPS |
| `PROXIES_CONFIABLES` | Solo si hay un proxy delante: ver [HTTPS](#5-https) |

**3.3. Construir y arrancar** (la primera vez tarda varios minutos):

```bash
docker compose build
docker compose up -d --wait
```

**3.4. Crear la base de datos y las cuentas iniciales:**

```bash
docker compose exec app php artisan migrate --force
docker compose exec app php artisan db:seed --force
```

El último comando carga permisos, roles y catálogos (tipos, marcas y modelos comunes), sin datos ficticios, y crea una cuenta por rol: `admin`, `encargado`, `consulta` y `pasante`.

> **Importante:** las contraseñas temporales se muestran **una sola vez**. Hay que anotarlas en ese momento; cada persona cambia la suya al entrar.

**3.5. Guardar una copia de `.env`** en un lugar seguro, fuera del servidor.

## 4. Comprobar que funciona

```bash
docker compose ps                                        # app y pgsql: healthy
curl -I http://localhost/up                              # 200 (con otro puerto: localhost:PUERTO)
```

En el navegador, con la dirección de `APP_URL`:

1. Entrar como `admin` con su contraseña temporal y cambiarla.
2. Crear una sede, un edificio y un piso en «Sedes y ambientes».
3. En «Usuarios y roles», desactivar las cuentas iniciales que no se vayan a usar.

Lo que puede hacer cada rol está en [docs/ROLES.md](docs/ROLES.md).

## 5. HTTPS

El contenedor atiende HTTP. El certificado va en un proxy delante: el del CPD, o Nginx en el mismo servidor. Ejemplo con Nginx y `PUERTO=8080`:

```nginx
server {
    listen 443 ssl;
    server_name red.ejemplo.edu.bo;
    ssl_certificate     /ruta/certificado.pem;
    ssl_certificate_key /ruta/clave.key;
    client_max_body_size 14m;

    location / {
        proxy_pass http://127.0.0.1:8080;
        proxy_set_header Host $host;
        proxy_set_header X-Forwarded-For $remote_addr;
        proxy_set_header X-Forwarded-Proto https;
    }
}
```

En `.env`:

- `APP_URL=https://...`
- `SESSION_SECURE_COOKIE=true`
- `PROXIES_CONFIABLES=` la IP del proxy. Si está en el mismo servidor, es la puerta de enlace de la red de Docker: `docker network inspect nautic_default --format '{{(index .IPAM.Config 0).Gateway}}'`

Aplicar con `docker compose up -d --wait`.

El puerto del contenedor debe quedar cerrado para los usuarios en el firewall. Docker abre sus puertos sin pasar por `ufw`: hay que comprobarlo desde otra PC.

## 6. Actualizar a una versión nueva

Desde `despliegue/`, reemplazar los archivos del programa **sin tocar `despliegue/.env`** (el archivo entregado no lo trae, así que no se pisa):

```bash
unzip -o nautic.zip -d /opt/nautic
```

Y aplicar:

```bash
docker compose build
docker compose up -d --wait
docker compose exec app php artisan migrate --force
```

## 7. Operación diaria

| Para | Comando (desde `despliegue/`) |
|---|---|
| Ver el estado | `docker compose ps` |
| Ver errores | `docker compose logs --tail 50 app` |
| Detener | `docker compose stop` |
| Arrancar | `docker compose up -d --wait` |
| Aplicar un cambio de `.env` | `docker compose up -d --wait` (`restart` no lo vuelve a leer) |

Los contenedores arrancan solos al reiniciar el servidor si el servicio de Docker está habilitado (`sudo systemctl enable docker`).

> **Nunca** usar `docker compose down -v`: borra la base y los archivos.

## 8. Problemas frecuentes

| Síntoma | Revisar |
|---|---|
| Al iniciar sesión vuelve al ingreso o da error 419 | `APP_URL` no coincide con la dirección usada, o `SESSION_SECURE_COOKIE=true` sin HTTPS |
| Error 500 | `docker compose logs --tail 50 app`. Recién instalado: falta el paso 3.4 |
| `app` se reinicia sin parar | Falta `APP_KEY` en `.env`; lo dice en `docker compose logs app` |
| `failed to mkdir … file exists` en el primer arranque | Repetir `docker compose up -d --wait` |
| `port is already allocated` | Otro programa usa el puerto: cambiar `PUERTO` y también `APP_URL` |
| La auditoría muestra siempre la misma IP | Falta `PROXIES_CONFIABLES` |
| Se perdió la contraseña temporal de `admin` | En una instalación nueva y sin datos: `docker compose exec app php artisan migrate:fresh --seed --force` (**borra todo** y muestra contraseñas nuevas) |

## 9. Sin Docker

La instalación prevista y probada es con Docker. Si el servidor no lo permite, estos son los datos para hacerlo a mano; la referencia exacta de cada paso es `despliegue/Dockerfile`.

- **Programas:** PHP 8.5 (la versión probada) con `pdo_pgsql`, `zip`, `gd` (con JPEG y WebP), `pcntl` y las extensiones habituales; Composer 2; Node.js 24 solo para compilar; Apache con `rewrite`, `headers` y `expires`; PostgreSQL 18 con la extensión `btree_gist`.
- **API:** en `backend/`, `composer install --no-dev --optimize-autoloader`.
- **Página web:** en `frontend/`, `npm ci && npm run build`, y copiar el contenido de `frontend/dist/` dentro de `backend/public/`.
- **Configuración:** `backend/.env` con las variables de `despliegue/.env.example` más las del bloque `environment` de `despliegue/compose.yaml` (`DB_HOST` es el servidor de PostgreSQL).
- **Apache y PHP:** `despliegue/apache.conf` (ajustar la ruta de `public/`) y `despliegue/php.ini`.
- **Permisos:** el usuario de Apache debe poder escribir en `backend/storage` y `backend/bootstrap/cache`.
- **Base y cuentas:** `php artisan migrate --force`, `php artisan db:seed --force`, `php artisan config:cache` y `php artisan route:cache`.
- **Tareas programadas:** cada minuto en `cron`, `php artisan schedule:run`.

## Contenido del proyecto

| Carpeta | Contenido |
|---|---|
| `backend/` | API en Laravel 13 (PHP) con PostgreSQL |
| `frontend/` | Página web en React + TypeScript |
| `despliegue/` | Producción: imagen, contenedores y configuración |
| `docs/` | [Roles y permisos](docs/ROLES.md), [desarrollo](docs/DESARROLLO.md) y base de datos |
