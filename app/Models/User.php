<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\HasDelegationGrants;
use App\Support\Audit;
use App\Support\Username;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Notifications\Notifiable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;

class User extends Authenticatable
{
    use HasApiTokens, HasDelegationGrants, HasFactory, Notifiable;

    protected static function booted(): void
    {
        // Every account has a login name: one not given is derived from the email (seeders, simulation, old forms).
        static::creating(function (User $user) {
            if (blank($user->username) && filled($user->email)) {
                $user->username = Username::fromEmail((string) $user->email);
            }
        });
        // Keeps legacy role_id/team writes (old forms, seeders, tests) mapped to grants.
        static::saved(function (User $user) {
            if ($user->wasRecentlyCreated || $user->wasChanged(['role_id', 'team'])) {
                $user->syncLegacyGrants();
            }
            if (! $user->wasRecentlyCreated && $user->wasChanged(['role_id', 'team'])) {
                $previous = $user->getPrevious();
                Audit::record('user.role_change', 'user', $user->id, null,
                    ['role_id' => $previous['role_id'] ?? $user->role_id, 'team' => $previous['team'] ?? $user->team], $user->only(['role_id', 'team']));
            }
        });
    }

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'username',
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
        'tour_completed_at' => 'datetime',
        'ai_disabled' => 'boolean',
    ];

    public function needsTour(): bool
    {
        return $this->tour_version === null || $this->tour_version < (int) config('olym.tour_version', 1);
    }

    /**
     * Define the relationship between User and Role.
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo
     */
    public function role()
    {
        return $this->belongsTo(\App\Models\Role::class);
    }

    /** Legacy role_id check; authorisation uses grants, see HasDelegationGrants. */
    public function hasRole(Role ...$roles): bool
    {
        return in_array(Role::tryFrom((int) $this->role_id), $roles, true);
    }

    public function isHost(): bool
    {
        return $this->isGloballyGranted('manage-users');
    }

    public function isAdmin(): bool
    {
        return $this->isHost() || $this->isGloballyGranted('manage-exam');
    }
}
