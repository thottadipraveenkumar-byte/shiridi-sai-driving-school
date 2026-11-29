<?php

namespace Tests\Feature\Security;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
    }

    public function test_standard_security_headers_and_csp_are_present_on_web_responses(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200);
        $response->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=()');
        $response->assertHeader('X-Permitted-Cross-Domain-Policies', 'none');

        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertNotNull($csp);
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("form-action 'self'", $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        $this->assertStringNotContainsString('upgrade-insecure-requests', $csp);
    }

    public function test_csp_supports_report_only_mode(): void
    {
        Config::set('security.csp.enabled', true);
        Config::set('security.csp.report_only', true);

        $response = $this->get('/login');

        $response->assertStatus(200);
        $this->assertNull($response->headers->get('Content-Security-Policy'));
        $this->assertNotNull($response->headers->get('Content-Security-Policy-Report-Only'));
    }

    public function test_hsts_is_never_sent_in_local_or_testing_environments(): void
    {
        Config::set('security.hsts.enabled', true);
        Config::set('security.force_https', true);

        $response = $this->get('/login', ['HTTPS' => 'on']);

        $response->assertStatus(200);
        $this->assertNull($response->headers->get('Strict-Transport-Security'));
    }

    public function test_hsts_and_upgrade_insecure_requests_are_sent_in_production_over_https(): void
    {
        $originalEnv = $this->app['env'];
        $this->app['env'] = 'production';

        try {
            Config::set('security.hsts.enabled', true);
            Config::set('security.hsts.max_age', 31536000);
            Config::set('security.hsts.include_subdomains', false);
            Config::set('security.hsts.preload', false);
            Config::set('security.force_https', true);

            $response = $this->get('/login');

            $response->assertStatus(200);
            $this->assertSame('max-age=31536000', $response->headers->get('Strict-Transport-Security'));

            $csp = $response->headers->get('Content-Security-Policy');
            $this->assertNotNull($csp);
            $this->assertStringContainsString('upgrade-insecure-requests', $csp);
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    public function test_session_cookie_security_defaults_are_hardened(): void
    {
        $this->assertTrue((bool) config('session.http_only'));
        $this->assertSame('lax', config('session.same_site'));
    }

    public function test_authenticated_inertia_and_whatsapp_webhook_work_with_security_headers(): void
    {
        $admin = User::factory()->create(['is_active' => true]);
        $admin->assignRole(Role::Admin);

        $dashboard = $this->actingAs($admin)->get('/admin/dashboard');
        $dashboard->assertStatus(200);
        $this->assertNotNull($dashboard->headers->get('Content-Security-Policy'));

        Config::set('services.whatsapp.verify_token', 'm102-verify-token');
        $webhook = $this->get('/webhooks/whatsapp?hub_mode=subscribe&hub_verify_token=m102-verify-token&hub_challenge=ok-123');
        $webhook->assertStatus(200);
        $webhook->assertSee('ok-123');
    }

    public function test_staging_emits_x_robots_tag_noindex_and_production_does_not_by_default(): void
    {
        Config::set('security.noindex', true);
        $stagingResponse = $this->get('/');
        $stagingResponse->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        Config::set('security.noindex', false);
        $prodResponse = $this->get('/');
        $this->assertNull($prodResponse->headers->get('X-Robots-Tag'));
    }
}
