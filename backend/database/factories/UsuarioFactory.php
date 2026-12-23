<?php

namespace Database\Factories;

use App\Modulos\Seguridad\Modelos\Usuario;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Usuario>
 */
class UsuarioFactory extends Factory
{
    protected $model = Usuario::class;

    public function definition(): array
    {
        return [
            'nombre' => fake()->name(),
            'usuario' => fake()->unique()->userName(),
            'correo' => fake()->unique()->safeEmail(),
            'password' => 'Clave12345',
            'activo' => true,
            'debe_cambiar_password' => false,
        ];
    }

    public function inactivo(): static
    {
        return $this->state(['activo' => false]);
    }

    public function debeCambiarPassword(): static
    {
        return $this->state(['debe_cambiar_password' => true]);
    }
}
