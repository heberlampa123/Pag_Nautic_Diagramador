<?php

namespace Database\Seeders;

use App\Modulos\Auditoria\Servicios\ServicioAuditoria;
use App\Modulos\Seguridad\Modelos\AsignacionRol;
use App\Modulos\Seguridad\Modelos\Rol;
use App\Modulos\Seguridad\Modelos\Usuario;
use App\Modulos\Seguridad\Servicios\PasswordTemporal;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /** Una cuenta por rol: usuario => [nombre, rol] */
    public const USUARIOS = [
        'admin' => ['Administrador', 'Administrador del sistema'],
        'encargado' => ['Encargado de Red', 'Encargado de red'],
        'consulta' => ['Usuario de Consulta', 'Consulta'],
        'pasante' => ['Pasante', 'Pasante'],
    ];

    /**
     * Datos iniciales del sistema. Se puede repetir: no cambia las cuentas que ya existen.
     */
    public function run(): void
    {
        // La auditoría empieza vacía. Al repetirlo en un sistema en uso, lo que agregue sí queda registrado.
        Usuario::exists() ? $this->cargar() : ServicioAuditoria::sinRegistrar(fn () => $this->cargar());
    }

    private function cargar(): void
    {
        $this->call([PermisosSeeder::class, TiposAmbienteSeeder::class, CatalogoSeeder::class, ModelosSeeder::class, TiposCableSeeder::class, DominiosSeeder::class]);

        $creados = [];
        foreach (self::USUARIOS as $usuario => [$nombre, $rol]) {
            if (Usuario::where('usuario', $usuario)->exists()) {
                continue;
            }
            $password = $this->password($usuario);
            $cuenta = Usuario::create([
                'usuario' => $usuario,
                'nombre' => $nombre,
                'password' => $password,
                // Cada persona define la suya en su primer acceso (RN-20).
                'debe_cambiar_password' => $usuario === 'admin' || ! app()->isLocal(),
            ]);
            AsignacionRol::create([
                'usuario_id' => $cuenta->id,
                'rol_id' => Rol::where('nombre', $rol)->value('id'),
                'ambito_tipo' => 'institucion',
                'ambito_id' => null,
            ]);
            $creados[] = [$usuario, $rol, $password];
        }

        if ($creados) {
            $this->command?->warn('Contraseñas temporales: anótelas, no se vuelven a mostrar.');
            $this->command?->table(['Usuario', 'Rol', 'Contraseña'], $creados);
        }
    }

    /** Conocida solo en desarrollo; en el servidor es aleatoria. */
    private function password(string $usuario): string
    {
        if (app()->isLocal()) {
            return $usuario === 'admin' ? 'Admin12345' : 'Prueba123';
        }

        return PasswordTemporal::generar();
    }
}
