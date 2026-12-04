<?php

namespace App\Enums;

enum AccionAuditoria: string
{
    case UsuarioCreado = 'usuario_creado';
    case UsuarioActualizado = 'usuario_actualizado';
    case PasswordRestablecida = 'password_restablecida';
    case UsuarioEliminado = 'usuario_eliminado';
    case EquipoRenombrado = 'equipo_renombrado';

    public function etiqueta(): string
    {
        return match ($this) {
            self::UsuarioCreado => 'Usuario creado',
            self::UsuarioActualizado => 'Usuario actualizado',
            self::PasswordRestablecida => 'Contraseña restablecida',
            self::UsuarioEliminado => 'Usuario eliminado',
            self::EquipoRenombrado => 'Equipo renombrado',
        };
    }
}
