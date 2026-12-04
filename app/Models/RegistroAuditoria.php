<?php

namespace App\Models;

use App\Enums\AccionAuditoria;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Acción de administración registrada: quién la hizo, qué hizo y qué cambió.
 */
class RegistroAuditoria extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'registros_auditoria';

    /**
     * @var list<string>
     */
    protected $fillable = ['user_id', 'autor_email', 'accion', 'descripcion', 'cambios'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'accion' => AccionAuditoria::class,
            'cambios' => 'array',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @param  array<string, array{antes: mixed, despues: mixed}>  $cambios
     */
    public static function registrar(User $autor, AccionAuditoria $accion, string $descripcion, array $cambios = []): self
    {
        return self::create([
            'user_id' => $autor->id,
            'autor_email' => $autor->email,
            'accion' => $accion,
            'descripcion' => $descripcion,
            'cambios' => $cambios === [] ? null : $cambios,
        ]);
    }
}
