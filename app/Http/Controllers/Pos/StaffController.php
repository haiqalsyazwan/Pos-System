<?php

namespace App\Http\Controllers\Pos;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class StaffController extends Controller
{
    private const SYSTEM_ROLES = ['Admin', 'Manager', 'Cashier'];

    public function users(): Response
    {
        return Inertia::render('pos/staff', [
            'tab' => 'users',
            'users' => User::query()->with('roles:id,name')->orderBy('name')->paginate(20),
            'roles' => Gate::any(['create users', 'edit users'])
                ? Role::query()->where('guard_name', 'web')->orderBy('name')->get(['id', 'name']) : [],
        ]);
    }

    public function createUser(Request $request): RedirectResponse
    {
        $data = $this->userData($request);
        DB::transaction(function () use ($data): void {
            $role = $this->roleById($data['role_id']);
            $this->authorizeGrant($role);
            $user = User::query()->create([
                'name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'],
            ]);
            $user->forceFill(['email_verified_at' => now()])->save();
            $user->syncRoles($role);
        }, 3);

        return to_route('pos.users')->with('notice', 'Staff account created.');
    }

    public function updateUser(Request $request, User $staff): RedirectResponse
    {
        $data = $this->userData($request, $staff);

        DB::transaction(function () use ($data, $staff): void {
            $staff = User::query()->lockForUpdate()->whereKey($staff->getKey())->firstOrFail();
            $role = $this->roleById($data['role_id']);

            $this->authorizeStaffTarget($staff);
            $this->authorizeGrant($role);

            if ($role->name !== 'Admin') {
                $this->preserveAdmin($staff);
            }

            $staff->fill([
                'name' => $data['name'], 'email' => $data['email'],
                ...(! empty($data['password']) ? ['password' => $data['password']] : []),
            ]);
            $staff->save();
            $staff->syncRoles($role);
        }, 3);

        return to_route('pos.users')->with('notice', 'Staff account updated.');
    }

    public function deleteUser(Request $request, User $staff): RedirectResponse
    {
        if ($request->user()?->getAuthIdentifier() === $staff->getKey()) {
            throw ValidationException::withMessages(['record' => 'You cannot delete the account you are using.']);
        }

        try {
            DB::transaction(function () use ($staff): void {
                $staff = User::query()->lockForUpdate()->whereKey($staff->getKey())->firstOrFail();
                $this->authorizeStaffTarget($staff);
                $this->preserveAdmin($staff);
                $staff->delete();
            }, 3);
        } catch (QueryException $exception) {
            if (! str_contains(strtolower($exception->getMessage()), 'foreign key constraint')) {
                throw $exception;
            }

            throw ValidationException::withMessages(['record' => 'This staff account is referenced by transaction history.']);
        }

        return to_route('pos.users')->with('notice', 'Staff account deleted.');
    }

    public function roles(): Response
    {
        return Inertia::render('pos/staff', [
            'tab' => 'roles',
            'roles' => Role::query()->where('guard_name', 'web')->with('permissions:id,name')->withCount('users')->orderBy('name')->get(),
            'permissions' => Permission::query()->where('guard_name', 'web')->orderBy('id')->pluck('name'),
            'systemRoles' => self::SYSTEM_ROLES,
        ]);
    }

    public function saveRole(Request $request, ?Role $role = null): RedirectResponse
    {
        if ($role?->exists) {
            $this->customRole($role);
            $this->authorizeGrant($role);
        }

        Gate::authorize('manage permissions');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::notIn(self::SYSTEM_ROLES), Rule::unique('roles')
                ->where('guard_name', 'web')->ignore($role?->getKey())],
            'permissions' => ['present', 'array', 'max:100'],
            'permissions.*' => ['required', 'string', 'distinct', Rule::exists('permissions', 'name')->where('guard_name', 'web')],
        ]);

        $this->authorizePermissions($data['permissions']);

        DB::transaction(function () use ($data, $role): void {
            $role ??= new Role(['guard_name' => 'web']);
            $role->guard_name = 'web';
            $role->name = $data['name'];
            $role->save();
            $role->syncPermissions($data['permissions']);
        }, 3);

        return to_route('pos.roles')->with('notice', 'Role saved.');
    }

    public function deleteRole(Role $role): RedirectResponse
    {
        $this->customRole($role);
        $this->authorizeGrant($role);

        DB::transaction(function () use ($role): void {
            if ($role->users()->exists()) {
                throw ValidationException::withMessages(['record' => 'Reassign staff before deleting this role.']);
            }

            $role->delete();
        }, 3);

        return to_route('pos.roles')->with('notice', 'Role deleted.');
    }

    /** @return array<string, mixed> */
    private function userData(Request $request, ?User $user = null): array
    {
        $request->merge(['email' => $request->string('email')->trim()->lower()->toString()]);

        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user?->getKey())],
            'password' => [$user ? 'nullable' : 'required', 'string', Password::min(12), 'max:128'],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')->where('guard_name', 'web')],
        ]);
    }

    private function roleById(int $id): Role
    {
        return Role::query()->where('guard_name', 'web')->findOrFail($id);
    }

    private function customRole(Role $role): void
    {
        abort_unless($role->guard_name === 'web', 404);

        if (in_array($role->name, self::SYSTEM_ROLES, true)) {
            throw ValidationException::withMessages(['record' => 'This built-in role is defined by the permission seeder.']);
        }
    }

    private function authorizeGrant(Role $role): void
    {
        $actor = Auth::user();
        abort_if($role->name === 'Admin' && ! ($actor instanceof User && $actor->hasRole('Admin', 'web')), 403);
        $this->authorizePermissions($role->permissions()->pluck('name'));
    }

    private function authorizeStaffTarget(User $target): void
    {
        $actor = Auth::user();
        abort_if($target->hasRole('Admin', 'web') && ! ($actor instanceof User && $actor->hasRole('Admin', 'web')), 403);
        $this->authorizePermissions($target->getAllPermissions()->pluck('name'));
    }

    /** @param iterable<string> $permissions */
    private function authorizePermissions(iterable $permissions): void
    {
        $actor = Auth::user();

        if ($actor instanceof User && $actor->hasRole('Admin', 'web')) {
            return;
        }

        foreach ($permissions as $permission) {
            Gate::authorize($permission);
        }
    }

    private function preserveAdmin(User $user): void
    {
        if ($user->hasRole('Admin', 'web') && User::query()->role('Admin', 'web')->count() <= 1) {
            throw ValidationException::withMessages(['role_id' => 'Keep at least one Admin account.']);
        }
    }
}
