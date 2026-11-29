<?php

namespace Tests\Feature\Auth;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\StudentProfile;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_users_redirect_to_their_role_dashboard_on_login_and_session_regenerates(): void
    {
        $roles = [
            [Role::Admin, '/admin/dashboard'],
            [Role::Instructor, '/instructor/dashboard'],
            [Role::Student, '/student/dashboard'],
        ];

        foreach ($roles as $idx => [$role, $expectedUrl]) {
            $user = User::factory()->create([
                'email' => "user{$idx}@example.test",
                'password' => Hash::make('Password@123'),
                'is_active' => true,
            ]);
            $user->assignRole($role);

            $oldSessionId = session()->getId();

            $response = $this->post('/login', [
                'email' => $user->email,
                'password' => 'Password@123',
            ]);

            $response->assertRedirect($expectedUrl);
            $this->assertAuthenticatedAs($user);
            $this->assertNotSame($oldSessionId, session()->getId());
            $this->assertDatabaseHas('audit_logs', [
                'action' => 'auth.login',
                'actor_user_id' => $user->id,
            ]);

            $this->post('/logout')->assertRedirect('/login');
            $this->assertGuest();
        }
    }

    public function test_login_is_rate_limited_after_five_failed_attempts(): void
    {
        $user = User::factory()->create([
            'email' => 'locked@example.test',
            'password' => Hash::make('Password@123'),
        ]);
        $user->assignRole(Role::Student);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', [
                'email' => 'locked@example.test',
                'password' => 'WrongPassword1',
            ])->assertSessionHasErrors('email');
        }

        $this->post('/login', [
            'email' => 'locked@example.test',
            'password' => 'Password@123',
        ])->assertSessionHasErrors('email');

        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.login_throttled']);
    }

    public function test_inactive_user_cannot_login_and_active_session_is_revoked_when_deactivated(): void
    {
        $student = User::factory()->create([
            'email' => 'inactive@example.test',
            'password' => Hash::make('Password@123'),
            'is_active' => false,
        ]);
        $student->assignRole(Role::Student);

        $this->post('/login', [
            'email' => $student->email,
            'password' => 'Password@123',
        ])->assertSessionHasErrors('email');
        $this->assertGuest();

        // Simulate deactivation mid-session
        $student->update(['is_active' => true]);
        StudentProfile::create([
            'user_id' => $student->id,
            'full_name' => $student->name,
        ]);
        $this->actingAs($student);
        $student->update(['is_active' => false]);

        $this->get('/student/dashboard')->assertRedirect('/login');
        $this->assertGuest();
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.session_revoked_inactive',
            'actor_user_id' => $student->id,
        ]);
    }

    public function test_password_reset_flow_updates_password_and_audits(): void
    {
        $user = User::factory()->create([
            'email' => 'reset@example.test',
            'password' => Hash::make('OldPass@123'),
        ]);
        $user->assignRole(Role::Student);

        $this->post('/forgot-password', ['email' => $user->email])
            ->assertSessionHas('status');

        $token = Password::broker()->createToken($user);

        $this->post('/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewPass@1234',
            'password_confirmation' => 'NewPass@1234',
        ])->assertRedirect('/login');

        $this->assertTrue(Hash::check('NewPass@1234', $user->fresh()->password));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.password_reset_completed',
            'actor_user_id' => $user->id,
        ]);
    }

    public function test_security_headers_are_applied_to_responses(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200)
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }
}
