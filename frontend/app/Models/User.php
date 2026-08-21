<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\QueryException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

#[Fillable(['name', 'email', 'password', 'role', 'is_active', 'last_login_at'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    public const DEFAULT_LOGIN = 'admin';
    public const DEFAULT_EMAIL = 'admin@vulnix.local';
    public const DEFAULT_PASSWORD = 'admin';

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
            'is_active' => 'boolean',
            'last_login_at' => 'datetime',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function markLoggedIn(): void
    {
        if (!self::tableHasColumn('last_login_at')) {
            return;
        }

        $this->forceFill(['last_login_at' => now()])->save();
    }

    public static function ensureDefaultAdmin(): ?self
    {
        try {
            if (!Schema::hasTable('users')) {
                return null;
            }

            $user = self::findDefaultAdmin();

            $attributes = [
                'name' => self::DEFAULT_LOGIN,
                'email' => self::DEFAULT_EMAIL,
                'password' => Hash::make(self::DEFAULT_PASSWORD),
                'email_verified_at' => now(),
            ];

            if (self::tableHasColumn('role')) {
                $attributes['role'] = 'admin';
            }

            if (self::tableHasColumn('is_active')) {
                $attributes['is_active'] = true;
            }

            if (self::tableHasColumn('last_login_at')) {
                $attributes['last_login_at'] = now();
            }

            if (!$user) {
                try {
                    return self::query()->create($attributes);
                } catch (QueryException) {
                    $user = self::findDefaultAdmin();
                    if (!$user) {
                        return null;
                    }
                }
            }

            $updates = [
                'name' => self::DEFAULT_LOGIN,
                'email' => self::DEFAULT_EMAIL,
            ];

            if (!Hash::check(self::DEFAULT_PASSWORD, (string) $user->password)) {
                $updates['password'] = $attributes['password'];
            }

            if (array_key_exists('role', $attributes)) {
                $updates['role'] = 'admin';
            }

            if (array_key_exists('is_active', $attributes)) {
                $updates['is_active'] = true;
            }

            $user->forceFill($updates)->save();

            return $user->refresh();
        } catch (QueryException) {
            return null;
        }
    }

    private static function tableHasColumn(string $column): bool
    {
        try {
            return Schema::hasTable('users') && Schema::hasColumn('users', $column);
        } catch (QueryException) {
            return false;
        }
    }

    private static function findDefaultAdmin(): ?self
    {
        return self::query()
            ->whereRaw('LOWER(email) = ?', [self::DEFAULT_EMAIL])
            ->orWhereRaw('LOWER(name) = ?', [self::DEFAULT_LOGIN])
            ->first();
    }
}
