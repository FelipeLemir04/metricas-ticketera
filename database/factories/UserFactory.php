<?php

namespace Database\Factories;

use App\Enums\Rol;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'debe_cambiar_password' => false,
            'remember_token' => Str::random(10),
            'rol' => Rol::Jefe,
            'equipo_ids' => [],
            'activo' => true,
        ];
    }

    /**
     * Indicate that the user is an administrator.
     */
    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'rol' => Rol::Admin,
        ]);
    }

    /**
     * Indicate that the user is the general director, who sees every team.
     */
    public function director(): static
    {
        return $this->state(fn (array $attributes) => [
            'rol' => Rol::Director,
            'equipo_ids' => [],
        ]);
    }

    /**
     * Indicate that the user is the head of the given teams.
     *
     * @param  list<int>  $equipoIds
     */
    public function jefeDe(array $equipoIds): static
    {
        return $this->state(fn (array $attributes) => [
            'rol' => Rol::Jefe,
            'equipo_ids' => $equipoIds,
        ]);
    }

    /**
     * Indicate that the user has been deactivated.
     */
    public function inactivo(): static
    {
        return $this->state(fn (array $attributes) => [
            'activo' => false,
        ]);
    }

    /**
     * Indicate that the user still has the temporary password given by an administrator.
     */
    public function conPasswordTemporal(): static
    {
        return $this->state(fn (array $attributes) => [
            'debe_cambiar_password' => true,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
