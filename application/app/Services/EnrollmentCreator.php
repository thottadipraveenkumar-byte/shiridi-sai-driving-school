<?php

namespace App\Services;

use App\Enums\EnrollmentStatus;
use App\Models\Course;
use App\Models\CourseEnrollment;
use App\Models\EnrollmentComponent;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class EnrollmentCreator
{
    public function __construct(
        private readonly RegistrationNumberGenerator $numbers,
        private readonly AuditLogger $audit,
    ) {}

    public function create(
        StudentProfile $studentProfile,
        Course $course,
        bool $simulatorIncluded,
        User $actor,
        ?string $notes = null,
        ?Request $request = null,
    ): CourseEnrollment {
        if (! $course->is_active) {
            throw new InvalidArgumentException('Cannot enroll a student in an inactive course.');
        }

        if ($simulatorIncluded && ! $course->simulator_supported) {
            throw new InvalidArgumentException('Selected course does not support simulator training.');
        }

        return DB::transaction(function () use ($studentProfile, $course, $simulatorIncluded, $actor, $notes, $request): CourseEnrollment {
            $course->load('components');
            $registrationNumber = $this->numbers->next();

            $enrollment = CourseEnrollment::create([
                'registration_number' => $registrationNumber,
                'student_profile_id' => $studentProfile->id,
                'course_id' => $course->id,
                'course_code_snapshot' => $course->code,
                'course_name_snapshot' => $course->name,
                'category_snapshot' => $course->category,
                'transmission_type_snapshot' => $course->transmission_type,
                'fee_snapshot' => $course->base_fee,
                'validity_days_snapshot' => $course->validity_days,
                'simulator_included' => $simulatorIncluded,
                'status' => EnrollmentStatus::PendingCommencement,
                'enrolled_at' => now(),
                'commencement_date' => null,
                'expiry_date' => null,
                'enrolled_by' => $actor->id,
                'notes' => $notes,
            ]);

            foreach ($course->components->where('is_active', true) as $component) {
                $isSimulator = $component->component_type === 'simulator';
                $isApplicable = $isSimulator ? $simulatorIncluded : true;

                EnrollmentComponent::create([
                    'course_enrollment_id' => $enrollment->id,
                    'source_component_id' => $component->id,
                    'code' => $component->code,
                    'name' => $component->name,
                    'component_type' => $component->component_type,
                    'is_applicable' => $isApplicable,
                    'is_required' => $isApplicable ? (bool) $component->is_required : false,
                    'required_sessions' => $isApplicable ? (int) $component->required_sessions : 0,
                    'required_minutes' => $isApplicable ? (int) $component->required_minutes : 0,
                    'sort_order' => $component->sort_order,
                ]);
            }

            $this->audit->log(
                action: 'enrollment.created',
                actor: $actor,
                auditable: $enrollment,
                newValues: [
                    'registration_number' => $enrollment->registration_number,
                    'student_profile_id' => $studentProfile->id,
                    'course_id' => $course->id,
                    'course_name_snapshot' => $enrollment->course_name_snapshot,
                    'fee_snapshot' => (string) $enrollment->fee_snapshot,
                    'simulator_included' => $simulatorIncluded,
                ],
                request: $request,
            );

            return $enrollment->load('components');
        });
    }
}
