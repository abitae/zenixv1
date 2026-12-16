<?php

namespace App\Models;

use App\Models\Inventario\Almacen;
use App\Models\Terceros\Vendedor;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property Carbon|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property Carbon|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property string|null $avatar
 * @property bool $activo
 * @property int|null $almacen_defecto_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['name', 'email', 'password', 'avatar', 'activo', 'almacen_defecto_id'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail, PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable, PasskeyAuthenticatable, TwoFactorAuthenticatable;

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
            'two_factor_confirmed_at' => 'datetime',
            'activo' => 'boolean',
            'permisos' => 'array',
        ];
    }

    public function esAdministrador(): bool
    {
        return $this->rol === 'administrador';
    }

    public function puede(string $permiso): bool
    {
        return $this->esAdministrador() || in_array($permiso, $this->permisos ?? [], true);
    }

    public function versionAcceso(): string
    {
        return hash('sha256', json_encode([$this->id, $this->rol, $this->permisos], JSON_THROW_ON_ERROR));
    }

    /** Almacenes (sucursales) a los que tiene acceso. */
    public function almacenes(): BelongsToMany
    {
        return $this->belongsToMany(Almacen::class, 'almacen_user');
    }

    public function almacenDefecto(): BelongsTo
    {
        return $this->belongsTo(Almacen::class, 'almacen_defecto_id');
    }

    /** Ficha de vendedor, si el usuario es vendedor. */
    public function vendedor(): HasOne
    {
        return $this->hasOne(Vendedor::class);
    }

    public function puedeAccederAlmacen(int $almacenId): bool
    {
        return $this->esAdministrador() || $this->almacenes()->whereKey($almacenId)->exists();
    }
}
