<?php

namespace Tests\Feature\Documents;

use App\Enums\AttendanceStatus;
use App\Enums\DocumentType;
use App\Enums\EnrollmentStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\VehicleStatus;
use App\Models\CertificateRecord;
use App\Models\Course;
use App\Models\CourseComponent;
use App\Models\CourseEnrollment;
use App\Models\DocumentTemplate;
use App\Models\DocumentTemplateVersion;
use App\Models\InstructorProfile;
use App\Models\IssuedDocument;
use App\Models\StudentProfile;
use App\Models\User;
use App\Models\Vehicle;
use App\Services\AttendanceService;
use App\Services\CompletionValidator;
use App\Services\EnrollmentCreator;
use App\Services\FinanceLedgerService;
use App\Services\SchedulingService;
use Database\Seeders\DocumentTemplateSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Tests\TestCase;

class DocumentAndCertificateTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $instructorUser;
    private InstructorProfile $instructor;
    private User $studentA;
    private User $studentB;
    private StudentProfile $profileA;
    private StudentProfile $profileB;
    private Vehicle $vehicle;
    private CourseEnrollment $enrollmentA;
    private CourseEnrollment $enrollmentB;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seed([RolePermissionSeeder::class, DocumentTemplateSeeder::class]);

        $this->admin = User::factory()->create(['email' => 'admin@example.test']);
        $this->admin->assignRole(Role::Admin);

        $this->instructorUser = User::factory()->create(['email' => 'inst@example.test']);
        $this->instructorUser->assignRole(Role::Instructor, $this->admin);
        $this->instructor = InstructorProfile::create([
            'user_id' => $this->instructorUser->id,
            'is_available_for_scheduling' => true,
        ]);

        $this->studentA = User::factory()->create(['email' => 'stua@example.test']);
        $this->studentA->assignRole(Role::Student, $this->admin);
        $this->profileA = StudentProfile::create([
            'user_id' => $this->studentA->id,
            'full_name' => 'Student Alpha',
            'phone' => '9000000011',
        ]);

        $this->studentB = User::factory()->create(['email' => 'stub@example.test']);
        $this->studentB->assignRole(Role::Student, $this->admin);
        $this->profileB = StudentProfile::create([
            'user_id' => $this->studentB->id,
            'full_name' => 'Student Beta',
            'phone' => '9000000022',
        ]);

        $this->vehicle = Vehicle::create([
            'registration_number' => 'TS09-DOC-01',
            'name_model' => 'Swift',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'seating_capacity' => 5,
            'status' => VehicleStatus::Active,
        ]);

        $course = Course::create([
            'code' => 'LMV-DOC-30',
            'name' => 'LMV Document Test',
            'category' => 'LMV',
            'transmission_type' => 'manual',
            'base_fee' => 4500.00,
            'validity_days' => 30,
            'simulator_supported' => false,
            'is_active' => true,
        ]);
        CourseComponent::create([
            'course_id' => $course->id,
            'code' => 'practical',
            'name' => 'On-Road Practical',
            'component_type' => 'practical',
            'is_required' => true,
            'required_sessions' => 1,
            'required_minutes' => 45,
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $creator = app(EnrollmentCreator::class);
        $this->enrollmentA = $creator->create($this->profileA, $course, false, $this->admin);
        $this->enrollmentB = $creator->create($this->profileB, $course, false, $this->admin);
    }

    public function test_all_non_certificate_documents_generate_pdfs_with_exact_formats_and_template_versioning(): void
    {
        $ledger = app(FinanceLedgerService::class);
        $invoice = $ledger->createInvoice($this->enrollmentA, $this->admin);
        $ledger->recordPayment($this->enrollmentA, $invoice, 2000, '2026-12-01', PaymentMethod::Upi, 'UPI-99', 'tok-doc-1', $this->admin);

        $types = [
            ['type' => 'form_14', 'paper' => 'a4', 'orientation' => 'portrait'],
            ['type' => 'admission_form', 'paper' => 'a4', 'orientation' => 'portrait'],
            ['type' => 'attendance_report', 'paper' => 'a4', 'orientation' => 'portrait'],
            ['type' => 'training_report', 'paper' => 'a4', 'orientation' => 'portrait'],
            ['type' => 'invoice', 'paper' => 'a5', 'orientation' => 'landscape', 'invoice_id' => $invoice->id],
            ['type' => 'final_payment_summary', 'paper' => 'a5', 'orientation' => 'landscape'],
        ];

        foreach ($types as $cfg) {
            $this->actingAs($this->admin)->post('/admin/documents/generate', [
                'document_type' => $cfg['type'],
                'course_enrollment_id' => $this->enrollmentA->id,
                'invoice_id' => $cfg['invoice_id'] ?? null,
            ])->assertRedirect();

            $doc = IssuedDocument::where('document_type', $cfg['type'])->latest('id')->firstOrFail();
            $this->assertSame($cfg['paper'], $doc->paper_size);
            $this->assertSame($cfg['orientation'], $doc->orientation);
            $this->assertSame(1, $doc->template_version_number);
            Storage::disk('local')->assertExists($doc->storage_path);
            $this->assertStringStartsWith('%PDF-', Storage::disk('local')->get($doc->storage_path));
        }

        // Admin updates Admission Form template -> creates v2, preserving existing v1 issued document
        $admissionTpl = DocumentTemplate::where('code', 'admission_form')->firstOrFail();
        $this->actingAs($this->admin)->put("/admin/documents/templates/{$admissionTpl->id}", [
            'name' => 'Admission Form Updated',
            'header_text' => 'Updated School Header',
            'footer_text' => 'Updated Footer',
            'effective_date' => '2026-12-01',
            'is_active' => true,
            'change_reason' => 'Updated header branding',
        ])->assertRedirect();

        $this->assertSame(2, $admissionTpl->fresh()->current_version);
        $oldIssued = IssuedDocument::where('document_type', 'admission_form')->firstOrFail();
        $this->assertSame(1, $oldIssued->template_version_number);
        $this->assertSame('Sri Shiridi Sai Driving School', $oldIssued->snapshot_data['header_text']);

        // Template versions are immutable
        $v1 = DocumentTemplateVersion::where('document_template_id', $admissionTpl->id)->where('version_number', 1)->firstOrFail();
        $this->expectException(LogicException::class);
        $v1->update(['name' => 'Tampered']);
    }

    public function test_completion_certificate_strict_gate_duplicate_prevention_and_reissue(): void
    {
        // 1. Incomplete enrollment blocked for both Admin and Instructor
        $this->actingAs($this->admin)->post('/admin/documents/generate', [
            'document_type' => 'completion_certificate',
            'course_enrollment_id' => $this->enrollmentA->id,
        ])->assertSessionHasErrors('enrollment');

        $this->actingAs($this->instructorUser)->post('/instructor/documents/generate', [
            'document_type' => 'completion_certificate',
            'course_enrollment_id' => $this->enrollmentA->id,
        ])->assertSessionHasErrors('enrollment');

        // 2. Complete training & validate completion
        $comp = $this->enrollmentA->components()->firstOrFail();
        $scheduling = app(SchedulingService::class);
        $session = $scheduling->proposeSession($this->enrollmentA, $comp, $this->instructor, $this->vehicle, '2026-12-07', '09:00', '09:45', $this->instructorUser);
        $scheduling->publishSession($session, $this->instructorUser);
        app(AttendanceService::class)->record($session, AttendanceStatus::Attended, 45, $this->instructorUser);
        app(CompletionValidator::class)->validateAndComplete($this->enrollmentA->fresh(), $this->admin);

        // 3. Certificate issuance now succeeds (A4 Landscape)
        $this->actingAs($this->instructorUser)->post('/instructor/documents/generate', [
            'document_type' => 'completion_certificate',
            'course_enrollment_id' => $this->enrollmentA->id,
        ])->assertRedirect();

        $doc = IssuedDocument::where('document_type', DocumentType::CompletionCertificate->value)->firstOrFail();
        $this->assertSame('a4', $doc->paper_size);
        $this->assertSame('landscape', $doc->orientation);
        $cert = CertificateRecord::firstOrFail();
        $this->assertFalse($cert->is_reissue);

        // 4. Duplicate certificate blocked
        $this->actingAs($this->admin)->post('/admin/documents/generate', [
            'document_type' => 'completion_certificate',
            'course_enrollment_id' => $this->enrollmentA->id,
        ])->assertSessionHasErrors('enrollment');

        // 5. Instructor cannot reissue or edit templates; Admin can reissue with reason
        $this->actingAs($this->instructorUser)->post("/admin/documents/{$doc->id}/reissue", ['reason' => 'No'])->assertForbidden();

        $this->actingAs($this->admin)->post("/admin/documents/{$doc->id}/reissue", [
            'reason' => 'Print smudge on original copy',
        ])->assertRedirect();

        $this->assertSame(2, CertificateRecord::count());
        $reissuedCert = CertificateRecord::latest('id')->firstOrFail();
        $this->assertTrue($reissuedCert->is_reissue);
        $this->assertSame($cert->id, $reissuedCert->replaces_certificate_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'document.certificate_reissued']);
    }

    public function test_student_ownership_and_idor_protection_on_documents(): void
    {
        $this->actingAs($this->admin)->post('/admin/documents/generate', [
            'document_type' => 'admission_form',
            'course_enrollment_id' => $this->enrollmentA->id,
        ])->assertRedirect();

        $docA = IssuedDocument::firstOrFail();

        // Student A can download own document
        $resA = $this->actingAs($this->studentA)->get("/student/documents/{$docA->id}/download");
        $resA->assertStatus(200);
        $this->assertStringStartsWith('%PDF-', $resA->getContent());

        // Student B gets 403 on Student A's document
        $this->actingAs($this->studentB)->get("/student/documents/{$docA->id}/download")->assertForbidden();

        // Student cannot generate or edit templates
        $this->actingAs($this->studentA)->post('/admin/documents/generate', [
            'document_type' => 'admission_form',
            'course_enrollment_id' => $this->enrollmentA->id,
        ])->assertForbidden();

        $tpl = DocumentTemplate::firstOrFail();
        $this->actingAs($this->studentA)->put("/admin/documents/templates/{$tpl->id}", [
            'name' => 'Tampered',
            'effective_date' => '2026-12-01',
            'change_reason' => 'Attack',
        ])->assertForbidden();
    }
}
