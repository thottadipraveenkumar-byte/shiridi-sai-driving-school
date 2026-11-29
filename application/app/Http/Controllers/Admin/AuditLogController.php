<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AuditLogController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AuditLog::class);

        $actionFilter = (string) $request->query('action', '');

        $query = AuditLog::with('actor:id,name,email')->latest('id');
        if ($actionFilter !== '') {
            $query->where('action', 'like', "%{$actionFilter}%");
        }

        $logs = $query->limit(100)->get()->map(fn (AuditLog $log) => [
            'id' => $log->id,
            'action' => $log->action,
            'actor_name' => $log->actor?->name ?? 'System / Anonymous',
            'actor_role' => $log->actor_role,
            'auditable_type' => $log->auditable_type ? class_basename($log->auditable_type) : null,
            'auditable_id' => $log->auditable_id,
            'reason' => $log->reason,
            'old_values' => $log->old_values,
            'new_values' => $log->new_values,
            'ip_address' => $log->ip_address,
            'created_at' => $log->created_at?->timezone('Asia/Kolkata')->format('d M Y, h:i:s A'),
        ]);

        return Inertia::render('Admin/AuditLogs/Index', [
            'logs' => $logs,
            'filters' => ['action' => $actionFilter],
        ]);
    }
}
