<?php

namespace App\Http\Controllers\Admin;

use App\Enums\VehicleStatus;
use App\Http\Controllers\Controller;
use App\Models\Vehicle;
use App\Models\VehicleMaintenance;
use App\Services\AuditLogger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class VehicleController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(): Response
    {
        Gate::authorize('viewAny', Vehicle::class);

        $vehicles = Vehicle::with(['maintenanceRecords' => fn ($q) => $q->limit(10)])
            ->orderBy('registration_number')
            ->get()
            ->map(fn (Vehicle $v) => [
                'id' => $v->id,
                'registration_number' => $v->registration_number,
                'name_model' => $v->name_model,
                'category' => $v->category,
                'transmission_type' => $v->transmission_type,
                'seating_capacity' => $v->seating_capacity,
                'status' => $v->status->value,
                'status_label' => $v->status->label(),
                'notes' => $v->notes,
                'maintenance_records' => $v->maintenanceRecords->map(fn (VehicleMaintenance $m) => [
                    'id' => $m->id,
                    'title' => $m->title,
                    'reason' => $m->reason,
                    'starts_at' => $m->starts_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                    'ends_at' => $m->ends_at?->timezone('Asia/Kolkata')->format('d M Y, h:i A'),
                    'status' => $m->status,
                ])->values()->all(),
            ]);

        return Inertia::render('Admin/Vehicles/Index', [
            'vehicles' => $vehicles,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Gate::authorize('manage', Vehicle::class);

        $validated = $request->validate([
            'registration_number' => ['required', 'string', 'max:40', 'unique:vehicles,registration_number'],
            'name_model' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', 'max:80'],
            'transmission_type' => ['required', Rule::in(['manual', 'automatic', 'both'])],
            'seating_capacity' => ['required', 'integer', 'min:1', 'max:60'],
            'status' => ['required', Rule::in(['active', 'inactive', 'maintenance'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $actor = $request->user();

        DB::transaction(function () use ($validated, $actor, $request) {
            $vehicle = Vehicle::create([
                ...$validated,
                'registration_number' => strtoupper(trim($validated['registration_number'])),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);

            $this->audit->log(
                action: 'vehicle.created',
                actor: $actor,
                auditable: $vehicle,
                newValues: [
                    'registration_number' => $vehicle->registration_number,
                    'status' => $vehicle->status->value,
                ],
                request: $request,
            );
        });

        return back()->with('success', 'Vehicle added successfully.');
    }

    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        Gate::authorize('manage', Vehicle::class);

        $validated = $request->validate([
            'registration_number' => ['required', 'string', 'max:40', Rule::unique('vehicles', 'registration_number')->ignore($vehicle->id)],
            'name_model' => ['required', 'string', 'max:120'],
            'category' => ['required', 'string', 'max:80'],
            'transmission_type' => ['required', Rule::in(['manual', 'automatic', 'both'])],
            'seating_capacity' => ['required', 'integer', 'min:1', 'max:60'],
            'status' => ['required', Rule::in(['active', 'inactive', 'maintenance'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $old = $vehicle->only(['registration_number', 'name_model', 'status']);

        DB::transaction(function () use ($vehicle, $validated, $old, $request) {
            $vehicle->update([
                ...$validated,
                'registration_number' => strtoupper(trim($validated['registration_number'])),
                'updated_by' => $request->user()->id,
            ]);

            $this->audit->log(
                action: 'vehicle.updated',
                actor: $request->user(),
                auditable: $vehicle,
                oldValues: $old,
                newValues: $vehicle->only(['registration_number', 'name_model', 'status']),
                request: $request,
            );
        });

        return back()->with('success', 'Vehicle updated.');
    }

    public function storeMaintenance(Request $request, Vehicle $vehicle): RedirectResponse
    {
        Gate::authorize('manage', Vehicle::class);

        $validated = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
        ]);

        $startsAt = CarbonImmutable::parse($validated['starts_at'], 'Asia/Kolkata');
        $endsAt = CarbonImmutable::parse($validated['ends_at'], 'Asia/Kolkata');

        DB::transaction(function () use ($vehicle, $validated, $startsAt, $endsAt, $request) {
            Vehicle::whereKey($vehicle->id)->lockForUpdate()->firstOrFail();

            $overlaps = VehicleMaintenance::where('vehicle_id', $vehicle->id)
                ->whereIn('status', ['scheduled', 'in_progress'])
                ->where('starts_at', '<', $endsAt->toDateTimeString())
                ->where('ends_at', '>', $startsAt->toDateTimeString())
                ->exists();

            if ($overlaps) {
                throw ValidationException::withMessages([
                    'starts_at' => 'This vehicle already has an overlapping maintenance block.',
                ]);
            }

            $maintenance = VehicleMaintenance::create([
                'vehicle_id' => $vehicle->id,
                'title' => $validated['title'],
                'reason' => $validated['reason'],
                'starts_at' => $startsAt->toDateTimeString(),
                'ends_at' => $endsAt->toDateTimeString(),
                'status' => 'scheduled',
                'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id,
            ]);

            $this->audit->log(
                action: 'vehicle_maintenance.created',
                actor: $request->user(),
                auditable: $maintenance,
                newValues: [
                    'vehicle_id' => $vehicle->id,
                    'starts_at' => $startsAt->toDateTimeString(),
                    'ends_at' => $endsAt->toDateTimeString(),
                ],
                reason: $validated['reason'],
                request: $request,
            );
        });

        return back()->with('success', 'Maintenance block scheduled.');
    }

    public function cancelMaintenance(Request $request, VehicleMaintenance $maintenance): RedirectResponse
    {
        Gate::authorize('manage', Vehicle::class);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        DB::transaction(function () use ($maintenance, $validated, $request) {
            $oldStatus = $maintenance->status;
            $maintenance->update([
                'status' => 'cancelled',
                'updated_by' => $request->user()->id,
            ]);

            $this->audit->log(
                action: 'vehicle_maintenance.cancelled',
                actor: $request->user(),
                auditable: $maintenance,
                oldValues: ['status' => $oldStatus],
                newValues: ['status' => 'cancelled'],
                reason: $validated['reason'],
                request: $request,
            );
        });

        return back()->with('success', 'Maintenance block cancelled.');
    }
}
