<?php

namespace Tests\Feature\Public;

use App\Enums\Role;
use App\Enums\VehicleStatus;
use App\Models\Course;
use App\Models\CourseComponent;
use App\Models\InAppNotification;
use App\Models\PublicEnquiry;
use App\Models\User;
use App\Models\Vehicle;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class PublicWebsiteAndSeoTest extends TestCase
{
    use RefreshDatabase;

    private Course $activeCourse;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);

        $this->admin = User::factory()->create(['is_active' => true]);
        $this->admin->assignRole(Role::Admin);

        $this->activeCourse = Course::create([
            'code' => 'LMV-PUB-30',
            'name' => 'LMV Public Test Course',
            'category' => 'LMV (Four-Wheeler)',
            'transmission_type' => 'manual',
            'base_fee' => 5500.00,
            'validity_days' => 30,
            'simulator_supported' => true,
            'description' => 'Comprehensive 30-day practical course.',
            'is_active' => true,
        ]);

        CourseComponent::create([
            'course_id' => $this->activeCourse->id,
            'code' => 'PRAC',
            'name' => 'On-Road Practical',
            'component_type' => 'practical',
            'is_required' => true,
            'required_sessions' => 10,
            'required_minutes' => 300,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        Vehicle::create([
            'registration_number' => 'TS09-SECRET-9999',
            'name_model' => 'Maruti Swift Dual Control',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'seating_capacity' => 5,
            'status' => VehicleStatus::Active,
            'notes' => 'Internal maintenance note not for public',
        ]);
    }

    public function test_all_public_pages_render_and_do_not_expose_private_vehicle_or_student_data(): void
    {
        $this->get('/')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $page) => $page
                ->component('Public/Home')
                ->has('featuredCourses', 1)
                ->where('school.phone', '+91 7288999947')
                ->where('school.registration_number', '2089/D2/2022')
                ->where('school.licence_number', '7/A2/2015')
            )
            ->assertDontSee('TS09-SECRET-9999')
            ->assertDontSee('Internal maintenance note not for public')
            ->assertDontSee('5500');

        $this->get('/about')->assertStatus(200)->assertInertia(fn (Assert $p) => $p->component('Public/About'));
        $this->get('/courses')->assertStatus(200)->assertInertia(fn (Assert $p) => $p->component('Public/Courses'));
        $this->get('/courses/LMV-PUB-30')->assertStatus(200)->assertInertia(fn (Assert $p) => $p->component('Public/CourseShow'));
        $this->get('/vehicles')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $p) => $p->component('Public/Vehicles'))
            ->assertDontSee('TS09-SECRET-9999');
        $this->get('/gallery')->assertStatus(200)->assertInertia(fn (Assert $p) => $p->component('Public/Gallery'));
        $this->get('/blog')->assertStatus(200)->assertInertia(fn (Assert $p) => $p->component('Public/Blog'));
        $this->get('/faqs')->assertStatus(200)->assertInertia(fn (Assert $p) => $p->component('Public/Faqs'));
        $this->get('/contact')->assertStatus(200)->assertInertia(fn (Assert $p) => $p->component('Public/Contact'));
        $this->get('/privacy-policy')->assertStatus(200)->assertInertia(fn (Assert $p) => $p->component('Public/PrivacyPolicy'));
    }

    public function test_public_enquiry_validates_sanitizes_persists_and_notifies_admin(): void
    {
        Mail::fake();

        $userCountBefore = User::count();

        $response = $this->from('/contact')->post('/enquiries', [
            'name' => '<b>Kiran Kumar</b>',
            'phone' => '+91 98765 43210',
            'email' => 'kiran@example.test',
            'course_id' => $this->activeCourse->id,
            'preferred_transmission' => 'manual',
            'message' => '<script>alert(1)</script>Interested in morning batch.',
            'source_page' => '/contact',
            'website' => '',
        ]);

        $response->assertRedirect('/contact');
        $response->assertSessionHas('success');

        // Public enquiry must NOT auto-create user accounts
        $this->assertSame($userCountBefore, User::count());

        $enquiry = PublicEnquiry::firstOrFail();
        $this->assertStringStartsWith('ENQ-', $enquiry->reference_code);
        $this->assertSame('Kiran Kumar', $enquiry->name);
        $this->assertSame('alert(1)Interested in morning batch.', $enquiry->message);
        $this->assertSame(PublicEnquiry::STATUS_NEW, $enquiry->status);

        $this->assertSame(1, InAppNotification::where('type', 'admin.enquiry_received')->count());
    }

    public function test_enquiry_honeypot_validation_and_rate_limiting(): void
    {
        Mail::fake();

        // Honeypot filled -> rejected
        $this->post('/enquiries', [
            'name' => 'Bot User',
            'phone' => '9876543210',
            'message' => 'Spam message',
            'website' => 'https://spam.example',
        ])->assertSessionHasErrors('form');

        $this->assertSame(0, PublicEnquiry::count());

        // Validation errors
        $this->post('/enquiries', [
            'name' => '',
            'phone' => '123',
            'message' => 'hi',
        ])->assertSessionHasErrors(['name', 'phone', 'message']);

        // Rate limiting: 6 allowed per 10 minutes per IP, 7th returns 429
        $ip = ['REMOTE_ADDR' => '10.10.10.99'];
        for ($i = 1; $i <= 6; $i++) {
            $this->withServerVariables($ip)->post('/enquiries', [
                'name' => "Visitor {$i}",
                'phone' => '+919876543210',
                'message' => 'Valid enquiry message '.$i,
                'website' => '',
            ])->assertStatus(302);
        }

        $this->withServerVariables($ip)->post('/enquiries', [
            'name' => 'Visitor 7',
            'phone' => '+919876543210',
            'message' => 'Seventh request should throttle',
            'website' => '',
        ])->assertStatus(429);
    }

    public function test_sitemap_and_dynamic_robots_txt_respect_environment(): void
    {
        $sitemap = $this->get('/sitemap.xml');
        $sitemap->assertStatus(200);
        $sitemap->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $sitemap->assertSee('/courses/LMV-PUB-30');
        $sitemap->assertSee('/privacy-policy');

        Config::set('security.noindex', false);
        $prodRobots = $this->get('/robots.txt');
        $prodRobots->assertStatus(200);
        $prodRobots->assertSee('Disallow: /admin');
        $prodRobots->assertSee('Sitemap:');

        Config::set('security.noindex', true);
        $stagingRobots = $this->get('/robots.txt');
        $stagingRobots->assertStatus(200);
        $stagingRobots->assertSee("User-agent: *\nDisallow: /");
    }

    public function test_admin_can_view_and_update_enquiries_while_public_cannot(): void
    {
        $this->get('/admin/enquiries')->assertRedirect('/login');

        $enquiry = PublicEnquiry::create([
            'reference_code' => 'ENQ-2026-00001',
            'name' => 'Test Visitor',
            'phone' => '+919876543210',
            'message' => 'Need timing details',
            'source_page' => '/contact',
            'status' => PublicEnquiry::STATUS_NEW,
        ]);

        $this->actingAs($this->admin)
            ->get('/admin/enquiries')
            ->assertStatus(200)
            ->assertInertia(fn (Assert $p) => $p
                ->component('Admin/Enquiries/Index')
                ->has('enquiries', 1)
            );

        $this->actingAs($this->admin)
            ->patch("/admin/enquiries/{$enquiry->id}", [
                'status' => PublicEnquiry::STATUS_CONTACTED,
                'admin_notes' => 'Called and scheduled visit.',
            ])
            ->assertRedirect();

        $this->assertSame(PublicEnquiry::STATUS_CONTACTED, $enquiry->fresh()->status);
    }
}
