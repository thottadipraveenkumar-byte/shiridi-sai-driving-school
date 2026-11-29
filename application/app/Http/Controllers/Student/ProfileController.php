<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\StudentProfile;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function show(Request $request): Response
    {
        $profile = StudentProfile::where('user_id', $request->user()->id)->firstOrFail();
        Gate::authorize('view', $profile);

        return Inertia::render('Student/Profile', [
            'profile' => $profile->toStudentArray(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $profile = StudentProfile::where('user_id', $request->user()->id)->firstOrFail();
        Gate::authorize('selfUpdate', $profile);

        // Strictly allow only student-editable contact/emergency fields.
        $validated = $request->validate([
            'phone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:500'],
            'emergency_contact_name' => ['nullable', 'string', 'max:150'],
            'emergency_contact_phone' => ['nullable', 'string', 'max:20'],
        ]);

        $old = $profile->only(array_keys($validated));

        DB::transaction(function () use ($profile, $validated, $old, $request) {
            $profile->update([
                ...$validated,
                'updated_by' => $request->user()->id,
            ]);

            $this->audit->log(
                action: 'student_profile.self_updated',
                actor: $request->user(),
                auditable: $profile,
                oldValues: $old,
                newValues: $validated,
                request: $request,
            );
        });

        return back()->with('success', 'Your contact details have been updated.');
    }
}
