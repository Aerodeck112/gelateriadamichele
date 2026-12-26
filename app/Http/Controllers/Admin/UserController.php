<?php

namespace App\Http\Controllers\Admin;

use App\Domain\Access\Audit;
use App\Domain\Access\Models\AuditLog;
use App\Domain\Access\Models\Role;
use App\Domain\Locations\Models\Location;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

class UserController extends Controller
{
    public function index()
    {
        return view('admin.users.index', ['users' => User::with('roles')->orderBy('name')->get(), 'locations' => Location::pluck('name', 'id')]);
    }

    public function edit(?User $user = null)
    {
        return view('admin.users.form', ['user' => $user ?? new User(['active' => true]), 'roles' => Role::orderBy('name')->get(), 'locations' => Location::orderBy('sort')->get()]);
    }

    /** Utilizatorul nou își stabilește singur parola, prin linkul de resetare; nu există parole implicite. */
    public function save(Request $request, ?User $user = null)
    {
        $data = $request->validate([
            'name' => 'required|max:255', 'email' => 'required|email|unique:users,email,'.($user?->id ?? 'NULL'), 'active' => 'nullable',
            'assignments' => 'array', 'assignments.*.role_id' => 'required|exists:roles,id', 'assignments.*.location_id' => 'nullable|exists:locations,id',
        ]);
        $admin = Role::where('code', 'administrator')->value('id');
        $assignments = collect($data['assignments'] ?? [])->unique(fn ($a) => $a['role_id'].'|'.($a['location_id'] ?? ''))->values();
        $keepsAdmin = $request->boolean('active') && $assignments->contains(fn ($a) => (int) $a['role_id'] === $admin && empty($a['location_id']));
        if ($user && ! $keepsAdmin && $this->isLastAdmin($user, $admin)) {
            return back()->withInput()->withErrors(['_' => 'Trebuie să rămână cel puțin un administrator activ.']);
        }
        $isNew = ! $user;
        DB::transaction(function () use (&$user, $data, $assignments, $request) {
            $user ??= new User(['password' => Hash::make(Str::random(40))]);
            $user->fill(['name' => $data['name'], 'email' => $data['email'], 'active' => $request->boolean('active')])->save();
            DB::table('role_user')->where('user_id', $user->id)->delete();
            foreach ($assignments as $a) {
                DB::table('role_user')->insert(['user_id' => $user->id, 'role_id' => $a['role_id'], 'location_id' => $a['location_id'] ?? null]);
            }
        });
        Audit::log($isNew ? 'utilizator.creat' : 'utilizator.modificat', $user, ['email' => $user->email, 'roluri' => $assignments->all(), 'activ' => $user->active]);
        $msg = 'Utilizator salvat.';
        if ($isNew) {
            try {
                Password::sendResetLink(['email' => $user->email]);
                $msg .= ' I s-a trimis un e-mail pentru stabilirea parolei.';
            } catch (\Throwable $e) {
                report($e);
                $msg .= ' E-mailul pentru parolă NU a putut fi trimis (verificați SMTP); utilizatorul poate folosi „Am uitat parola”.';
            }
        }

        return redirect()->route('admin.users.index')->with('status', $msg);
    }

    public function resetTwoFactor(User $user)
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null, 'two_factor_last_step' => null])->save();
        Audit::log('2fa.resetat', $user);

        return back()->with('status', 'Verificarea în doi pași a fost resetată; utilizatorul o va configura din nou la următoarea autentificare.');
    }

    private function isLastAdmin(User $user, int $adminRole): bool
    {
        $admins = DB::table('role_user')->join('users', 'users.id', '=', 'role_user.user_id')->where('role_id', $adminRole)->whereNull('location_id')->where('users.active', true)->pluck('user_id');

        return $admins->contains($user->id) && $admins->unique()->count() === 1;
    }

    public function roles()
    {
        return view('admin.users.roles', ['roles' => Role::with('permissions')->orderBy('id')->get(), 'resources' => config('permisiuni.resurse'), 'actions' => config('permisiuni.actiuni')]);
    }

    public function saveRole(Request $request, ?Role $role = null)
    {
        $data = $request->validate(['name' => 'required|max:255', 'code' => 'required|alpha_dash|max:60|unique:roles,code,'.($role?->id ?? 'NULL'), 'permissions' => 'array', 'permissions.*' => 'string|max:80']);
        abort_if($role?->code === 'administrator', 422, 'Rolul Administrator are întotdeauna toate drepturile.');
        $valid = [];
        foreach ($data['permissions'] ?? [] as $p) {
            [$r, $a] = explode('.', $p, 2) + [1 => ''];
            if (isset(config('permisiuni.resurse')[$r], config('permisiuni.actiuni')[$a])) {
                $valid[] = $p;
            }
        }
        DB::transaction(function () use (&$role, $data, $valid, $request) {
            $role ??= new Role;
            $role->fill(['name' => $data['name'], 'code' => $data['code'], 'requires_2fa' => $request->boolean('requires_2fa')])->save();
            $role->permissions()->delete();
            foreach (array_unique($valid) as $p) {
                $role->permissions()->create(['permission' => $p]);
            }
        });
        Audit::log('rol.salvat', $role, ['permissions' => $valid]);

        return back()->with('status', 'Rol salvat.');
    }

    public function audit(Request $request)
    {
        $logs = AuditLog::query()
            ->when($request->query('user'), fn ($q, $v) => $q->where('user_id', $v))
            ->when($request->query('action'), fn ($q, $v) => $q->where('action', 'like', addcslashes($v, '%_\\').'%'))
            ->when($request->query('from'), fn ($q, $v) => $q->whereDate('created_at', '>=', $v))
            ->when($request->query('to'), fn ($q, $v) => $q->whereDate('created_at', '<=', $v))
            ->orderByDesc('id')->paginate(50)->withQueryString();

        return view('admin.users.audit', ['logs' => $logs, 'users' => User::orderBy('name')->pluck('name', 'id')]);
    }
}
