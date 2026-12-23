# Desarrollo

Guía para programar en el sistema. El despliegue en producción está en el [README](../README.md).

## Puesta en marcha (desarrollo)

```bash
# Backend: PHP, PostgreSQL (en Docker)
cd backend
cp .env.example .env            # solo la primera vez
composer install                # vendor/ local: el Dockerfile de Sail y el editor
docker compose up -d            # en WSL/Linux también: ./vendor/bin/sail up -d
# vendor/ del contenedor vive en el volumen sail-vendor (leerlo desde C:\ es lento):
docker compose exec laravel.test bash -c "composer install && chown -R sail:sail vendor"   # primera vez y al cambiar dependencias
docker compose exec laravel.test php artisan key:generate   # solo la primera vez
docker compose exec laravel.test php artisan migrate --seed

# Frontend (http://localhost:5173, reenvía /api y /sanctum al backend)
cd ../frontend
npm install
npm run dev
```

## Módulos

| Módulo backend (`app/Modulos/`) | Frontend (`src/funcionalidades/`) |
|---|---|
| Seguridad, Auditoria | seguridad, auditoria |
| Infraestructura, Organizacion | infraestructura, planos, organizacion |
| Catalogo, Dispositivos, Importacion | catalogo, dispositivos, importacion |
| TopologiaFisica | topologia, conexiones, mapa |
| TopologiaLogica | topologia, vlans |
| Consultas | consultas, reportes |

Cada módulo del backend contiene `Modelos/`, `Controladores/`, `Solicitudes/`, `Recursos/`, `Servicios/`, `Politicas/` y `rutas.php` (se carga automáticamente bajo `/api` con `auth:sanctum`).

## Próxima versión: puntos de red (rosetas)

Esta versión no los incluye: cada equipo va directo al patch panel. Todo lo demás ya está programado y probado (`crearTipoRoseta()` en las pruebas). Para activarlos, en desarrollo o en producción:

```bash
php artisan db:seed --class=PuntosRedSeeder --force   # en producción: docker compose exec app php artisan…
```

Crea el tipo «Punto de red (roseta)» con dos modelos (simple y doble). Con eso aparecen solos su ícono, su convención de nombres y su capa en el plano, y los cables se siguen a través de ellas (equipo → roseta → patch panel → switch). No cambia los cables que ya existen.
