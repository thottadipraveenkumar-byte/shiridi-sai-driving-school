<?php

namespace App\Http\Middleware;

use App\Services\AuditLogger;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user || ! $user->hasAnyRole($roles)) {
            if ($user) {
                $this->audit->log(
                    action: 'access.denied_role',
                    actor: $user,
                    newValues: [
                        'required_roles' => $roles,
                        'path' => $request->path(),
                    ],
                    request: $request,
                );
            }

            abort(403, 'You are not authorized to access this area.');
        }

        return $next($request);
    }
}
