<?php

namespace App\Modules\Administracion\Models;

use App\Modules\Shared\Concerns\RegistroProtegido;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Spatie\Permission\Traits\HasRoles;

class Usuario extends Authenticatable
{
    use HasRoles, RegistroProtegido;

    protected $table = 'usuarios';

    protected $fillable = [
        'nombre_encargado', 'personal_id', 'usuario', 'password', 'activo',
        'ultimo_acceso_en', 'cierre_forzado_en', 'bloqueado_en', 'motivo_bloqueo',
    ];

    protected $hidden = ['password', 'remember_token'];

    protected $casts = [
        'personal_id' => 'integer',
        'password' => 'hashed',
        'activo' => 'boolean',
        'ultimo_acceso_en' => 'datetime',
        'cierre_forzado_en' => 'datetime',
        'bloqueado_en' => 'datetime',
    ];

    public function historialRoles(): HasMany
    {
        return $this->hasMany(HistorialRolUsuario::class, 'usuario_id');
    }

    public function asignacionesJefeTaller(): HasMany
    {
        return $this->hasMany(AsignacionJefeTaller::class, 'usuario_id');
    }

    /**
     * Rol activo de la sesion actual. Si no hay sesion iniciada con rol_activo
     * y el usuario posee exactamente un rol, usa ese unico rol por defecto.
     */
    public function rolActivo(): ?string
    {
        $enSesion = session('rol_activo');
        if (is_string($enSesion) && $enSesion !== '') {
            return $this->hasRole($enSesion) ? $enSesion : null;
        }

        return $this->roles->count() === 1 ? $this->roles->first()?->name : null;
    }

    /**
     * REGLAS.md seccion 6: los permisos se evaluan SOLO contra el rol activo
     * de la sesion, nunca contra la union de todos los roles asignados.
     */
    public function hasPermissionTo($permission, $guardName = null): bool
    {
        $rolActivo = $this->rolActivo();
        if ($rolActivo === null) {
            return false;
        }

        $rol = $this->roles->firstWhere('name', $rolActivo);

        return $rol !== null && $rol->hasPermissionTo($permission, $guardName);
    }
}
