<?php

namespace Tests\Feature;

use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class DesignSystemTest extends TestCase
{
    public function test_design_system_route_renders_in_testing_environment(): void
    {
        $this->get('/design-system')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page->component('DesignSystem'));
    }

    public function test_role_preview_routes_render_for_valid_roles(): void
    {
        foreach (['admin', 'instructor', 'student'] as $role) {
            $this->get("/preview/{$role}")
                ->assertStatus(200)
                ->assertInertia(fn (Assert $page) => $page
                    ->component('Preview/RoleShell')
                    ->where('role', $role)
                );
        }
    }

    public function test_invalid_role_preview_returns_404(): void
    {
        $this->get('/preview/staff')->assertNotFound();
    }

    public function test_preview_routes_are_blocked_in_production_environment(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            $this->get('/design-system')->assertNotFound();
            $this->get('/preview/admin')->assertNotFound();
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }
}
