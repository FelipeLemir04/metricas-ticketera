<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Rol;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @var list<string>
     */
    protected $fillable = ['name', 'email', 'password', 'debe_cambiar_password', 'rol', 'activo'];

    /**
     * @var list<string>
     */
    protected $hidden = ['password', 'remember_token'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'debe_cambiar_password' => 'boolean',
            'rol' => Rol::class,
            'activo' => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->rol === Rol::Admin;
    }

    /**
     * El director general ve todos los equipos sin necesidad de tenerlos asignados.
     */
    public function veTodosLosEquipos(): bool
    {
        return $this->rol === Rol::Director;
    }

    /**
     * Equipos (ticketeras) a cargo de un jefe, en el orden en que se le asignaron.
     *
     * @return BelongsToMany<Equipo, $this>
     */
    public function equipos(): BelongsToMany
    {
        return $this->belongsToMany(Equipo::class)->orderByPivot('id');
    }

    /**
     * Ids de los equipos que el usuario tiene asignados.
     *
     * @return list<int>
     */
    public function equiposAsignados(): array
    {
        return $this->equipos()->pluck('equipos.id')->map(fn ($id) => (int) $id)->all();
    }
}
