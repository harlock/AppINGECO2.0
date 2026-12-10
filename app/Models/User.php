<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'telefono',
        'password',
        'ap_paterno',
        'ap_materno',
        'id_mesa',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * The attributes that should be cast.
     *
     * @var array<string, string>
     */
    protected $casts = [
        'email_verified_at' => 'datetime',
    ];
    public function roles(): HasMany
    {
        return $this->hasMany(UserRole::class);
    }

    public function scopeForMesaRole(Builder $query, int $role): Builder
    {
        return $query->join('user_roles', 'user_roles.user_id', '=', 'users.id')
            ->where('user_roles.role', $role)
            ->select('users.*');
    }

    public function activeRole(): ?int
    {
        $roles = $this->roles->pluck('role')->map(fn ($role) => (int) $role);
        $selected = (int) session('active_role.' . $this->id, $this->user_type ?? UserRole::AUTHOR);

        return $roles->containsStrict($selected) ? $selected : $roles->sort()->first();
    }

    public function mesaForRole(int $role): ?int
    {
        $mesa = $this->roles->firstWhere('role', $role)?->mesa_id;

        return $mesa === null ? null : (int) $mesa;
    }
}
