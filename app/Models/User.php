<?php

namespace App\Models;

use App\Enums\Role;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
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
        'password',
        'role_id', // Add role_id here
        'team',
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
        'password' => 'hashed',
    ];

    /**
     * Define the relationship between User and Role.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function role()
    {
        return $this->belongsTo(\App\Models\Role::class);
    }

    public function delegation()
    {
        return $this->belongsTo(Delegation::class);
    }

    /**
     * Assign a role to the user.
     *
     * @param  mixed  $role
     * @return \Illuminate\Database\Eloquent\Model
     */
    public function assignRole($role)
    {
        return $this->update(['role_id' => $role->id]);
    }

    public function hasRole(Role ...$roles): bool
    {
        return in_array(Role::tryFrom((int) $this->role_id), $roles, true);
    }

    public function isHost(): bool
    {
        return $this->hasRole(Role::Host);
    }

    public function isAdmin(): bool
    {
        return $this->hasRole(Role::Host, Role::Admin);
    }
}
