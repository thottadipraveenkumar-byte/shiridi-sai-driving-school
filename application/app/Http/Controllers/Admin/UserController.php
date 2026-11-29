<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Role as RoleEnum;
use App\Http\Controllers\Controller;
use App\Models\InstructorProfile;
use App\Models\Role;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', User::class);

        $users = User::with('roles')
            ->latest('id')
            ->get()
            ->map(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'phone' => $u->phone,
                'role' => $u->roleName(),
                'role_label' => $u->primaryRole()?->label ?? 'Unassigned',
                'is_active' => $u->is_active,
                'last_login_at' => $u->last_login_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
            ]);

        return Inertia::render('Admin/Users/Index', [
            'users' => $users,
            'roles' => Role::orderBy('id')->get(['name', 'label']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('create', User::class);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'role' => ['required', Rule::in([RoleEnum::Admin->value, RoleEnum::Instructor->value, RoleEnum::Student->value])],
            'password' => ['required', Password::min(8)->mixedCase()->numbers()],
        ]);

        $actor = $request->user();

        DB::transaction(function () use ($validated, $actor, $request) {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'password' => Hash::make($validated['password']),
                'is_active' => true,
            ]);

            $user->assignRole($validated['role'], $actor);

            if ($validated['role'] === RoleEnum::Student->value) {
                StudentProfile::create([
                    'user_id' => $user->id,
                    'full_name' => $user->name,
                    'phone' => $user->phone,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);
            } elseif ($validated['role'] === RoleEnum::Instructor->value) {
                InstructorProfile::create([
                    'user_id' => $user->id,
                    'phone' => $user->phone,
                ]);
            }

            $this->audit->log(
                action: 'user.created',
                actor: $actor,
                auditable: $user,
                newValues: [
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $validated['role'],
                ],
                request: $request,
            );
        });

        return back()->with('success', 'User created successfully.');
    }

    public function updateStatus(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('updateStatus', $user);

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $old = ['is_active' => $user->is_active];

        DB::transaction(function () use ($user, $validated, $old, $request) {
            $user->update(['is_active' => (bool) $validated['is_active']]);

            $this->audit->log(
                action: 'user.status_changed',
                actor: $request->user(),
                auditable: $user,
                oldValues: $old,
                newValues: ['is_active' => $user->is_active],
                reason: $validated['reason'],
                request: $request,
            );
        });

        return back()->with('success', 'User account status updated.');
    }

    public function updateRole(Request $request, User $user): RedirectResponse
    {
        Gate::authorize('updateRole', $user);

        $validated = $request->validate([
            'role' => ['required', Rule::in([RoleEnum::Admin->value, RoleEnum::Instructor->value, RoleEnum::Student->value])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $oldRole = $user->roleName();
        if ($oldRole === $validated['role']) {
            return back()->with('success', 'Role unchanged.');
        }

        $actor = $request->user();

        DB::transaction(function () use ($user, $validated, $oldRole, $actor, $request) {
            $user->assignRole($validated['role'], $actor);

            if ($validated['role'] === RoleEnum::Student->value && ! $user->studentProfile) {
                StudentProfile::create([
                    'user_id' => $user->id,
                    'full_name' => $user->name,
                    'phone' => $user->phone,
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);
            } elseif ($validated['role'] === RoleEnum::Instructor->value && ! $user->instructorProfile) {
                InstructorProfile::create([
                    'user_id' => $user->id,
                    'phone' => $user->phone,
                ]);
            }

            $this->audit->log(
                action: 'user.role_changed',
                actor: $actor,
                auditable: $user,
                oldValues: ['role' => $oldRole],
                newValues: ['role' => $validated['role']],
                reason: $validated['reason'],
                request: $request,
            );
        });

        return back()->with('success', 'User role updated and audited.');
    }
}
