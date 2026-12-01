<?php

namespace App\Models;

use App\Enums\Role;
use App\Models\Concerns\HasDelegationGrants;
use App\Support\Audit;
use App\Support\RecoveryEmail;
use App\Support\Username;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Notifications\Notification;
use Laravel\Sanctum\HasApiTokens;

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
        'recovery_email',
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

    /**
     * Where a password reset link for this account goes: the recovery email when set, else the
     * account's own address unless that is at the test-account domain (not a real mailbox), else
     * nowhere. The link itself always names the account's own email, so the reset finds the account.
     */
    public function passwordResetAddress(): ?string
    {
        if (filled($this->recovery_email)) {
            return (string) $this->recovery_email;
        }

        return filled($this->email) && ! RecoveryEmail::inTestDomain((string) $this->email) ? (string) $this->email : null;
    }

    /** Password resets follow passwordResetAddress(); every other mail goes to the account's email. */
    public function routeNotificationForMail(?Notification $notification = null): ?string
    {
        return $notification instanceof ResetPassword ? $this->passwordResetAddress() : $this->email;
    }

    public function needsTour(): bool
    {
        return $this->tour_version === null || $this->tour_version < (int) config('olym.tour_version', 1);
    }

    /**
     * Define the relationship between User and Role.
     *
     * @return BelongsTo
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
