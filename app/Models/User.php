<?php

namespace App\Models;

use App\Support\Rbac;
use Database\Factories\UserFactory;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthentication;
use Filament\Auth\MultiFactor\App\Concerns\InteractsWithAppAuthenticationRecovery;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthenticationRecovery;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable implements FilamentUser, HasAppAuthentication, HasAppAuthenticationRecovery, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, InteractsWithAppAuthentication, InteractsWithAppAuthenticationRecovery, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'phone', 'locale', 'is_staff', 'is_active', 'client_id', 'last_login_at', 'can_approve_orders'];

    protected $hidden = ['password', 'remember_token'];

    protected static function booted(): void
    {
        // Désactivation (M20) : sessions ouvertes et jetons d'API révoqués immédiatement.
        static::updated(function (User $u) {
            if ($u->wasChanged('is_active') && ! $u->is_active) {
                if (config('session.driver') === 'database') {
                    DB::table(config('session.table', 'sessions'))->where('user_id', $u->id)->delete();
                }
                $u->tokens()->delete();
                $u->forceFill(['remember_token' => null])->saveQuietly();
            }
        });
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'can_approve_orders' => 'boolean',
            'password' => 'hashed',
            'is_staff' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** Seul le personnel actif accède au back-office ; les clients utilisent l'espace client. */
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_staff && $this->is_active && $this->roles()->exists();
    }

    /** MFA obligatoire pour la direction, la finance, les administrateurs et les responsables (ENF-SEC-03). */
    public function requiresMfa(): bool
    {
        return $this->hasAnyRole(Rbac::MFA_ROLES);
    }

    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function tickets(): BelongsToMany
    {
        return $this->belongsToMany(Ticket::class, 'ticket_user');
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        $this->notify(new ResetPassword($token));
    }
}
