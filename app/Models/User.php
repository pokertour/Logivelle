<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'])]
class User extends Authenticatable implements \Laravel\Passport\Contracts\OAuthenticatable
{
    protected static function booted(): void
    {
        // Apply to password, remembered sessions, SSO, two-factor challenges and alert recipients.
        static::addGlobalScope('active', fn ($query) => $query->where('users.suspended', false));
    }

    /** @use HasFactory<UserFactory> */
    use \Laravel\Passport\HasApiTokens, HasFactory, \Laravel\Fortify\TwoFactorAuthenticatable, Notifiable;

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
}
