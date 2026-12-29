<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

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
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'usuario_rol', 'id_usuario', 'id_rol')
            ->withTimestamps();
    }

    /**
     * Reemplaza los roles del usuario por los indicados.
     *
     * @param  list<string>  $nombres
     */
    public function sincronizarRoles(array $nombres): void
    {
        $ids = array_map(
            fn (string $nombre): int => Role::query()->firstOrCreate(['nombre' => $nombre])->id,
            array_unique($nombres)
        );

        $this->roles()->sync($ids);
    }

    public function hasRole(string $nombre): bool
    {
        return $this->roles()->where('nombre', $nombre)->exists();
    }

    /**
     * @param  list<string>  $nombres
     */
    public function hasAnyRole(array $nombres): bool
    {
        return $this->roles()->whereIn('nombre', $nombres)->exists();
    }
}
