<?php

namespace App\Models;

use App\Domain\Access\Models\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'active'];

    protected $hidden = ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes'];

    private ?array $grantCache = null;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'password' => 'hashed',
            'active' => 'boolean',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
        ];
    }

    public function roles()
    {
        return $this->belongsToMany(Role::class)->withPivot('location_id');
    }

    /** @return array<int, array{location: ?int, permissions: string[]}> */
    private function grants(): array
    {
        return $this->grantCache ??= $this->roles()->with('permissions')->get()->map(fn (Role $r) => [
            'location' => $r->pivot->location_id === null ? null : (int) $r->pivot->location_id,
            'permissions' => $r->permissions->pluck('permission')->all(),
        ])->all();
    }

    public function flushGrants(): void
    {
        $this->grantCache = null;
    }

    private static function matches(array $granted, string $permission): bool
    {
        [$resource, $action] = explode('.', $permission, 2) + [1 => ''];
        foreach ($granted as $g) {
            if ($g === '*' || $g === $permission || $g === "{$resource}.*" || $g === "*.{$action}") {
                return true;
            }
        }

        return false;
    }

    /**
     * Verificare pe resursă, acțiune și locație.
     * $locationId = null înseamnă o resursă fără locație: este suficientă orice atribuire cu permisiunea respectivă
     * DOAR dacă $requireGlobal este false; resursele globale sensibile cer atribuire fără restricție de locație.
     */
    public function allows(string $permission, ?int $locationId = null, bool $requireGlobal = false): bool
    {
        if (! $this->active) {
            return false;
        }
        foreach ($this->grants() as $g) {
            if (! self::matches($g['permissions'], $permission)) {
                continue;
            }
            if ($g['location'] === null) {
                return true;
            }
            if ($locationId !== null ? $g['location'] === $locationId : ! $requireGlobal) {
                return true;
            }
        }

        return false;
    }

    /** Locațiile pe care permisiunea este valabilă: null = toate, [] = niciuna. */
    public function locationScope(string $permission): ?array
    {
        $ids = [];
        foreach ($this->active ? $this->grants() : [] as $g) {
            if (self::matches($g['permissions'], $permission)) {
                if ($g['location'] === null) {
                    return null;
                }
                $ids[] = $g['location'];
            }
        }

        return array_values(array_unique($ids));
    }

    public function requiresTwoFactor(): bool
    {
        return $this->roles()->where('requires_2fa', true)->exists();
    }

    public function hasTwoFactor(): bool
    {
        return $this->two_factor_confirmed_at !== null && $this->two_factor_secret !== null;
    }
}
