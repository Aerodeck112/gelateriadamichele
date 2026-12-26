<?php

namespace App\Admin;

use App\Domain\Inventory\Models\Warehouse;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Restricția pe locație pentru gestiuni: gestiunile fără locație (laborator, depozit) cer drept nerestricționat. */
final class Scope
{
    public static function warehouses(User $user, string $permission): Builder
    {
        $ids = $user->locationScope($permission);
        $q = Warehouse::query()->orderBy('code');

        return $ids === null ? $q : $q->whereIn('location_id', $ids ?: [0]);
    }

    public static function warehouseIds(User $user, string $permission): array
    {
        return self::warehouses($user, $permission)->pluck('id')->all();
    }

    public static function authorize(User $user, string $permission, ?Warehouse $warehouse): void
    {
        abort_unless($warehouse && $user->allows($permission, $warehouse->location_id, requireGlobal: true), 403, 'Nu aveți acces la această gestiune.');
    }
}
