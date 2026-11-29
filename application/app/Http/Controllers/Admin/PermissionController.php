<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role as RoleEnum;
use App\Http\Controllers\Controller;
use App\Models\Permission;
use App\Models\Role;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PermissionController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        $roles = Role::with('permissions:id,name')->orderBy('id')->get()->map(fn (Role $r) => [
            'id' => $r->id,
            'name' => $r->name,
            'label' => $r->label,
            'description' => $r->description,
            'permission_names' => $r->permissions->pluck('name')->values()->all(),
        ]);

        $permissions = Permission::orderBy('group')->orderBy('id')->get(['id', 'name', 'group', 'label', 'description']);

        return Inertia::render('Admin/Permissions/Index', [
            'roles' => $roles,
            'permissions' => $permissions,
        ]);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        if ($role->name === RoleEnum::Admin->value) {
            return back()->with('error', 'Admin permissions cannot be restricted.');
        }

        $validated = $request->validate([
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'exists:permissions,name'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $oldPermissions = $role->permissions()->pluck('name')->sort()->values()->all();
        $newPermissionIds = Permission::whereIn('name', $validated['permissions'])->pluck('id')->all();

        DB::transaction(function () use ($role, $newPermissionIds, $oldPermissions, $validated, $request) {
            $role->permissions()->sync($newPermissionIds);
            $newPermissions = $role->permissions()->pluck('name')->sort()->values()->all();

            $this->audit->log(
                action: 'role.permissions_updated',
                actor: $request->user(),
                auditable: $role,
                oldValues: ['permissions' => $oldPermissions],
                newValues: ['permissions' => $newPermissions],
                reason: $validated['reason'],
                request: $request,
            );
        });

        return back()->with('success', "{$role->label} permissions updated and audited.");
    }
}
