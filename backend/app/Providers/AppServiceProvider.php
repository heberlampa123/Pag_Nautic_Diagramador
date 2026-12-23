<?php

namespace App\Providers;

use App\Modulos\Catalogo\Modelos\CategoriaDispositivo;
use App\Modulos\Catalogo\Modelos\ConvencionNombre;
use App\Modulos\Catalogo\Modelos\DefinicionAtributo;
use App\Modulos\Catalogo\Modelos\Fabricante;
use App\Modulos\Catalogo\Modelos\ModeloDispositivo;
use App\Modulos\Catalogo\Modelos\PlantillaPuerto;
use App\Modulos\Catalogo\Modelos\TipoDispositivo;
use App\Modulos\Catalogo\Politicas\CatalogoPolitica;
use App\Modulos\Dispositivos\Modelos\Adjunto;
use App\Modulos\Dispositivos\Modelos\Dispositivo;
use App\Modulos\Dispositivos\Modelos\Mantenimiento;
use App\Modulos\Dispositivos\Politicas\DispositivoPolitica;
use App\Modulos\Infraestructura\Modelos\Ambiente;
use App\Modulos\Infraestructura\Modelos\Edificio;
use App\Modulos\Infraestructura\Modelos\Piso;
use App\Modulos\Infraestructura\Modelos\Sede;
use App\Modulos\Infraestructura\Modelos\TipoAmbiente;
use App\Modulos\Infraestructura\Politicas\InfraestructuraPolitica;
use App\Modulos\Organizacion\Modelos\Custodio;
use App\Modulos\Organizacion\Modelos\UnidadOrganizacional;
use App\Modulos\Organizacion\Politicas\CustodioPolitica;
use App\Modulos\Organizacion\Politicas\OrganizacionPolitica;
use App\Modulos\Seguridad\Modelos\AsignacionRol;
use App\Modulos\Seguridad\Modelos\Permiso;
use App\Modulos\Seguridad\Modelos\PermisoExcepcional;
use App\Modulos\Seguridad\Modelos\Rol;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\Seguridad\Politicas\SeguridadPolitica;
use App\Modulos\Seguridad\Servicios\ServicioAmbitos;
use App\Modulos\TopologiaFisica\Modelos\CategoriaCable;
use App\Modulos\TopologiaFisica\Modelos\Conexion;
use App\Modulos\TopologiaFisica\Modelos\ExtremoConexion;
use App\Modulos\TopologiaFisica\Modelos\Interfaz;
use App\Modulos\TopologiaFisica\Modelos\TipoCable;
use App\Modulos\TopologiaLogica\Modelos\AsignacionIp;
use App\Modulos\TopologiaLogica\Modelos\AsociacionInalambrica;
use App\Modulos\TopologiaLogica\Modelos\ConcesionDhcp;
use App\Modulos\TopologiaLogica\Modelos\ConfiguracionRouter;
use App\Modulos\TopologiaLogica\Modelos\DominioDireccionamiento;
use App\Modulos\TopologiaLogica\Modelos\EnlaceLogico;
use App\Modulos\TopologiaLogica\Modelos\RangoDhcp;
use App\Modulos\TopologiaLogica\Modelos\RedInalambrica;
use App\Modulos\TopologiaLogica\Modelos\RedVlan;
use App\Modulos\TopologiaLogica\Modelos\Subred;
use App\Modulos\TopologiaLogica\Modelos\Vlan;
use App\Modulos\TopologiaLogica\Politicas\DireccionamientoPolitica;
use App\Modulos\TopologiaLogica\Politicas\RedesPolitica;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Una instancia por petición: guarda en memoria las cadenas de lugares ya consultadas.
        $this->app->scoped(ServicioAmbitos::class);
    }

    public function boot(): void
    {
        // Sin esto, detrás de un proxy la auditoría guardaría la IP del proxy y no la del usuario.
        TrustProxies::at(config('app.proxies'));

        // Nombres cortos para los tipos guardados en la base (ej. auditorias.auditable_tipo).
        // Cada módulo agrega aquí sus modelos auditables.
        Relation::morphMap([
            'usuario' => Usuario::class,
            'rol' => Rol::class,
            'permiso' => Permiso::class,
            'asignacion_rol' => AsignacionRol::class,
            'permiso_excepcional' => PermisoExcepcional::class,
            'sede' => Sede::class,
            'edificio' => Edificio::class,
            'piso' => Piso::class,
            'ambiente' => Ambiente::class,
            'tipo_ambiente' => TipoAmbiente::class,
            'unidad_organizacional' => UnidadOrganizacional::class,
            'custodio' => Custodio::class,
            'categoria_dispositivo' => CategoriaDispositivo::class,
            'tipo_dispositivo' => TipoDispositivo::class,
            'definicion_atributo' => DefinicionAtributo::class,
            'fabricante' => Fabricante::class,
            'modelo_dispositivo' => ModeloDispositivo::class,
            'plantilla_puerto' => PlantillaPuerto::class,
            'convencion_nombre' => ConvencionNombre::class,
            'dispositivo' => Dispositivo::class,
            'mantenimiento' => Mantenimiento::class,
            'adjunto' => Adjunto::class,
            'interfaz' => Interfaz::class,
            'tipo_cable' => TipoCable::class,
            'categoria_cable' => CategoriaCable::class,
            'conexion' => Conexion::class,
            'extremo_conexion' => ExtremoConexion::class,
            'dominio_direccionamiento' => DominioDireccionamiento::class,
            'vlan' => Vlan::class,
            'subred' => Subred::class,
            'rango_dhcp' => RangoDhcp::class,
            'asignacion_ip' => AsignacionIp::class,
            'enlace_logico' => EnlaceLogico::class,
            'red_inalambrica' => RedInalambrica::class,
            'asociacion_inalambrica' => AsociacionInalambrica::class,
            'configuracion_router' => ConfiguracionRouter::class,
            'concesion_dhcp' => ConcesionDhcp::class,
            'red_vlan' => RedVlan::class,
        ]);

        // Modelos de los parámetros de ruta. Van aquí y no en los archivos de rutas: con `route:cache`
        // (producción) esos archivos no se ejecutan y el parámetro llegaría como texto.
        foreach ([
            'categoria' => CategoriaDispositivo::class,
            'tipo' => TipoDispositivo::class,
            'marca' => Fabricante::class,
            'modelo' => ModeloDispositivo::class,
            'dispositivo' => Dispositivo::class,
            'adjunto' => Adjunto::class,
            'sede' => Sede::class,
            'edificio' => Edificio::class,
            'piso' => Piso::class,
            'ambiente' => Ambiente::class,
            'unidad' => UnidadOrganizacional::class,
            'custodio' => Custodio::class,
            'conexion' => Conexion::class,
            'dominio' => DominioDireccionamiento::class,
            'subred' => Subred::class,
            'reserva' => AsignacionIp::class,
            'enlace' => EnlaceLogico::class,
            'red' => RedInalambrica::class,
        ] as $parametro => $modelo) {
            Route::model($parametro, $modelo);
        }

        // Políticas: cada módulo registra aquí las de sus modelos.
        Gate::policy(Usuario::class, SeguridadPolitica::class);
        Gate::policy(Rol::class, SeguridadPolitica::class);
        Gate::policy(PermisoExcepcional::class, SeguridadPolitica::class);
        foreach ([Sede::class, Edificio::class, Piso::class, Ambiente::class] as $lugar) {
            Gate::policy($lugar, InfraestructuraPolitica::class);
        }
        Gate::policy(UnidadOrganizacional::class, OrganizacionPolitica::class);
        Gate::policy(Custodio::class, CustodioPolitica::class);
        Gate::policy(CategoriaDispositivo::class, CatalogoPolitica::class);
        Gate::policy(TipoDispositivo::class, CatalogoPolitica::class);
        Gate::policy(Fabricante::class, CatalogoPolitica::class);
        Gate::policy(ModeloDispositivo::class, CatalogoPolitica::class);
        Gate::policy(ConvencionNombre::class, CatalogoPolitica::class);
        Gate::policy(Dispositivo::class, DispositivoPolitica::class);
        Gate::policy(TipoCable::class, CatalogoPolitica::class);
        Gate::policy(DominioDireccionamiento::class, DireccionamientoPolitica::class);
        Gate::policy(Vlan::class, RedesPolitica::class);
        Gate::policy(Subred::class, RedesPolitica::class);
    }
}
