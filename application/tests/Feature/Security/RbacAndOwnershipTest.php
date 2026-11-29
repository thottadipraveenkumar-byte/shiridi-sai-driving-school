<?php

namespace Tests\Feature\Security;

use App\Enums\Role as RoleEnum;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\StudentProfile;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;
use LogicException;
use Tests\TestCase;

class RbacAndOwnershipTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $instructor;
    private User $studentA;
    private User $studentB;
    private StudentProfile $profileA;
    private StudentProfile $profileB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['email' => 'admin@example.test']);
        $this->admin->assignRole(RoleEnum::Admin);

        $this->instructor = User::factory()->create(['email' => 'instructor@example.test']);
        $this->instructor->assignRole(RoleEnum::Instructor, $this->admin);

        $this->studentA = User::factory()->create(['email' => 'studenta@example.test']);
        $this->studentA->assignRole(RoleEnum::Student, $this->admin);
        $this->profileA = StudentProfile::create([
            'user_id' => $this->studentA->id,
            'full_name' => 'Student Alpha',
            'phone' => '9000000011',
            'notes' => 'Confidential staff note A',
        ]);

        $this->studentB = User::factory()->create(['email' => 'studentb@example.test']);
        $this->studentB->assignRole(RoleEnum::Student, $this->admin);
        $this->profileB = StudentProfile::create([
            'user_id' => $this->studentB->id,
            'full_name' => 'Student Beta',
            'phone' => '9000000022',
            'notes' => 'Confidential staff note B',
        ]);
    }

    public function test_guests_cannot_access_protected_routes(): void
    {
        $routes = [
            '/profile',
            '/admin/dashboard',
            '/admin/users',
            '/admin/permissions',
            '/admin/audit-logs',
            '/instructor/dashboard',
            '/instructor/students',
            '/student/dashboard',
            '/student/profile',
        ];

        foreach ($routes as $uri) {
            $this->get($uri)->assertRedirect('/login');
        }
    }

    public function test_student_and_instructor_cannot_access_admin_routes_or_escalate_roles(): void
    {
        $this->actingAs($this->studentA);
        $this->get('/admin/dashboard')->assertForbidden();
        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/permissions')->assertForbidden();
        $this->get('/admin/audit-logs')->assertForbidden();
        $this->get('/instructor/dashboard')->assertForbidden();
        $this->get('/instructor/students')->assertForbidden();

        $this->post('/admin/users', [
            'name' => 'Escalated',
            'email' => 'esc@example.test',
            'role' => 'admin',
            'password' => 'Password@123',
        ])->assertForbidden();

        $this->actingAs($this->instructor);
        $this->get('/admin/dashboard')->assertForbidden();
        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/permissions')->assertForbidden();
        $this->get('/admin/audit-logs')->assertForbidden();
        $this->get('/student/dashboard')->assertForbidden();
        $this->patch("/admin/users/{$this->instructor->id}/role", [
            'role' => 'admin',
            'reason' => 'Self escalation attempt',
        ])->assertForbidden();

        $this->assertDatabaseHas('audit_logs', ['action' => 'access.denied_role']);
    }

    public function test_only_three_roles_exist_and_staff_role_is_rejected(): void
    {
        $this->assertSame(['admin', 'instructor', 'student'], Role::orderBy('id')->pluck('name')->all());

        $this->actingAs($this->admin)
            ->post('/admin/users', [
                'name' => 'Invalid Staff',
                'email' => 'staff@example.test',
                'role' => 'staff',
                'password' => 'Password@123',
            ])
            ->assertSessionHasErrors('role');
    }

    public function test_admin_cannot_deactivate_or_demote_self(): void
    {
        $this->actingAs($this->admin);

        $this->patch("/admin/users/{$this->admin->id}/status", [
            'is_active' => false,
            'reason' => 'Accidental self lock',
        ])->assertForbidden();

        $this->patch("/admin/users/{$this->admin->id}/role", [
            'role' => 'student',
            'reason' => 'Accidental self demotion',
        ])->assertForbidden();
    }

    public function test_student_is_strictly_scoped_to_own_profile_and_cannot_view_staff_notes_or_other_students(): void
    {
        // Policy checks for cross-student isolation
        $this->assertTrue(Gate::forUser($this->studentA)->allows('view', $this->profileA));
        $this->assertTrue(Gate::forUser($this->studentA)->allows('selfUpdate', $this->profileA));
        $this->assertFalse(Gate::forUser($this->studentA)->allows('view', $this->profileB));
        $this->assertFalse(Gate::forUser($this->studentA)->allows('selfUpdate', $this->profileB));
        $this->assertFalse(Gate::forUser($this->studentA)->allows('update', $this->profileA));

        // Own profile endpoint never leaks staff notes
        $this->actingAs($this->studentA)
            ->get('/student/profile')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Student/Profile')
                ->where('profile.id', $this->profileA->id)
                ->where('profile.full_name', 'Student Alpha')
                ->missing('profile.notes')
            );

        // Attempt to tamper with full_name or notes via self-update is ignored
        $this->actingAs($this->studentA)
            ->patch('/student/profile', [
                'phone' => '9888877777',
                'address' => 'Updated Address',
                'full_name' => 'Tampered Name',
                'notes' => 'Tampered Notes',
            ])
            ->assertRedirect();

        $this->profileA->refresh();
        $this->assertSame('9888877777', $this->profileA->phone);
        $this->assertSame('Student Alpha', $this->profileA->full_name);
        $this->assertSame('Confidential staff note A', $this->profileA->notes);
    }

    public function test_admin_permission_and_role_changes_are_audited_and_audit_logs_are_immutable(): void
    {
        $this->actingAs($this->admin);

        $instructorRole = Role::where('name', 'instructor')->firstOrFail();

        $this->put("/admin/permissions/{$instructorRole->id}", [
            'permissions' => ['instructor.dashboard.view', 'students.profile.view'],
            'reason' => 'Restrict profile editing temporarily',
        ])->assertRedirect();

        $this->assertFalse($this->instructor->fresh()->hasPermission('students.profile.update'));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'role.permissions_updated',
            'actor_user_id' => $this->admin->id,
            'reason' => 'Restrict profile editing temporarily',
        ]);

        // Instructor now blocked from updating student profile
        $this->actingAs($this->instructor)
            ->patch("/instructor/students/{$this->profileA->id}", [
                'full_name' => 'Blocked Edit',
            ])
            ->assertForbidden();

        // Audit logs cannot be modified or deleted
        $log = AuditLog::firstOrFail();
        $this->expectException(LogicException::class);
        $log->update(['reason' => 'Tampered']);
    }

    public function test_audit_log_cannot_be_deleted(): void
    {
        $log = AuditLog::create([
            'action' => 'test.immutable',
            'created_at' => now(),
        ]);

        $this->expectException(LogicException::class);
        $log->delete();
    }
}
