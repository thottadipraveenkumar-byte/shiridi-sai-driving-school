<?php

use App\Http\Middleware\EnsureLocalOrTesting;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Home', [
        'appName' => config('app.name'),
        'timezone' => config('app.timezone'),
    ]);
});

if (app()->environment(['local', 'testing'])) {
    Route::middleware(EnsureLocalOrTesting::class)->group(function () {
        Route::get('/design-system', fn () => Inertia::render('DesignSystem'));

        Route::get('/preview/{role}', function (string $role) {
            return Inertia::render('Preview/RoleShell', [
                'role' => $role,
            ]);
        })->whereIn('role', ['admin', 'instructor', 'student']);
    });
}
