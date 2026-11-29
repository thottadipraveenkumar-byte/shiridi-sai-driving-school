<?php

namespace App\Models;

use App\Enums\Role as RoleEnum;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'phone', 'password', 'is_active', 'last_login_at', 'last_login_ip'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'last_login_at' => 'datetime',
            'is_active' => 'boolean',
            'password' => 'hashed',
        ];
    }

    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'user_roles')
            ->withPivot('assigned_by')
            ->withTimestamps();
    }

    public function studentProfile(): HasOne
    {
        return $this->hasOne(StudentProfile::class);
    }

    public function instructorProfile(): HasOne
    {
        return $this->hasOne(InstructorProfile::class);
    }

    public function primaryRole(): ?Role
    {
        if ($this->relationLoaded('roles')) {
            return $this->roles->first();
        }

        return $this->roles()->first();
    }

    public function roleName(): ?string
    {
        return $this->primaryRole()?->name;
    }

    public function roleEnum(): ?RoleEnum
    {
        $name = $this->roleName();

        return $name ? RoleEnum::tryFrom($name) : null;
    }

    public function hasRole(RoleEnum|string $role): bool
    {
        $target = $role instanceof RoleEnum ? $role->value : $role;

        return $this->roleName() === $target;
    }

    public function hasAnyRole(array $roles): bool
    {
        $current = $this->roleName();
        if (! $current) {
            return false;
        }

        foreach ($roles as $role) {
            $target = $role instanceof RoleEnum ? $role->value : $role;
            if ($current === $target) {
                return true;
            }
        }

        return false;
    }

    public function hasPermission(string $permission): bool
    {
        $role = $this->primaryRole();
        if (! $role) {
            return false;
        }

        if ($role->relationLoaded('permissions')) {
            return $role->permissions->contains('name', $permission);
        }

        return $role->permissions()->where('name', $permission)->exists();
    }

    public function assignRole(RoleEnum|string $role, ?User $assignedBy = null): void
    {
        $roleName = $role instanceof RoleEnum ? $role->value : $role;
        $roleModel = Role::where('name', $roleName)->firstOrFail();

        $this->roles()->sync([
            $roleModel->id => ['assigned_by' => $assignedBy?->id],
        ]);
        $this->unsetRelation('roles');
    }

    public function dashboardRoute(): string
    {
        return $this->roleEnum()?->dashboardRoute() ?? 'login';
    }
}
