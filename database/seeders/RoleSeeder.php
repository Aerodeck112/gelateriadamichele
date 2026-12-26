<?php

namespace Database\Seeders;

use App\Domain\Access\Models\Role;
use Illuminate\Database\Seeder;

/** Roluri inițiale. Repetabil: nu suprascrie permisiunile modificate ulterior din panou. */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('permisiuni.roluri') as $code => $def) {
            $role = Role::firstOrCreate(['code' => $code], ['name' => $def['name'], 'requires_2fa' => $def['requires_2fa']]);
            if ($role->wasRecentlyCreated) {
                foreach ($def['permissions'] as $p) {
                    $role->permissions()->create(['permission' => $p]);
                }
            }
        }
    }
}
