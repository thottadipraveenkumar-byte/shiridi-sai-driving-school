<?php

namespace App\Http\Controllers\Instructor;

use App\Http\Controllers\Controller;
use App\Models\StudentProfile;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class StudentProfileController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        Gate::authorize('viewAny', StudentProfile::class);

        $students = StudentProfile::with('user:id,email,is_active')
            ->latest('id')
            ->get()
            ->map(fn (StudentProfile $p) => [
                'id' => $p->id,
                'full_name' => $p->full_name,
                'email' => $p->user?->email,
                'phone' => $p->phone,
                'is_active' => (bool) $p->user?->is_active,
            ]);

        return Inertia::render('Instructor/Students/Index', [
            'students' => $students,
        ]);
    }

    public function show(StudentProfile $studentProfile): Response
    {
        Gate::authorize('view', $studentProfile);
        $studentProfile->load('user:id,email,is_active');

        return Inertia::render('Instructor/Students/Show', [
            'profile' => [
                'id' => $studentProfile->id,
                'full_name' => $studentProfile->full_name,
                'email' => $studentProfile->user?->email,
                'phone' => $studentProfile->phone,
                'address' => $studentProfile->address,
                'emergency_contact_name' => $studentProfile->emergency_contact_name,
                'emergency_contact_phone' => $studentProfile->emergency_contact_phone,
                'date_of_birth' => $studentProfile->date_of_birth?->format('Y-m-d'),
                'notes' => $studentProfile->notes,
                'is_active' => (bool) $studentProfile->user?->is_active,
            ],
        ]);
    }

    public function update(Request $request, StudentProfile $studentProfile): RedirectResponse
    {
        Gate::authorize('update', $studentProfile);

        $validated = $request->validate([
            'full_name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:500'],
            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:20'],
            'date_of_birth' => ['nullable', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $old = $studentProfile->only(array_keys($validated));

        DB::transaction(function () use ($studentProfile, $validated, $old, $request) {
            $studentProfile->update([
                ...$validated,
                'updated_by' => $request->user()->id,
            ]);

            $this->audit->log(
                action: 'student_profile.updated',
                actor: $request->user(),
                auditable: $studentProfile,
                oldValues: $old,
                newValues: $validated,
                request: $request,
            );
        });

        return back()->with('success', 'Student profile updated.');
    }
}
