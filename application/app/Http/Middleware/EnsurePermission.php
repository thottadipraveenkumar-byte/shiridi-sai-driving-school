<?php

namespace App\Http\Middleware;

use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsurePermission
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Request $request, Closure $next, string $permission): Response
    {
        $user = $request->user();

        if (! $user || ! $user->hasPermission($permission)) {
            if ($user) {
                $this->audit->log(
                    action: 'access.denied_permission',
                    actor: $user,
                    newValues: [
                        'required_permission' => $permission,
                        'path' => $request->path(),
                    ],
                    request: $request,
                );
            }

            abort(403, 'You do not have permission to perform this action.');
        }

        return $next($request);
    }
}
