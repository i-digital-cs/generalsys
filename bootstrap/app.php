<?php

use App\Http\Middleware\EnsureRole;
use App\Http\Middleware\EnsureUserIsActive;
use App\Http\Middleware\ResolveAppModule;
use App\Http\Middleware\SetLocale;
use App\Services\Attendance\AttendanceRequestDiagnostics;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Hostinger / shared hosting terminates TLS at the proxy.
        $middleware->trustProxies(at: '*');

        $middleware->web(append: [
            SetLocale::class,
            ResolveAppModule::class,
            EnsureUserIsActive::class,
        ]);
        $middleware->alias([
            'role' => EnsureRole::class,
        ]);
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/home');
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // TokenMismatchException is prepared into HttpException(419) before renderables.
        $exceptions->renderable(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson()) {
                return null;
            }

            $diagnostics = app(AttendanceRequestDiagnostics::class);
            if ($diagnostics->isClockMutationPath($request)) {
                $diagnostics->logFailure($request, 'csrf_mismatch', 419);
                // Safe GET resume only — never re-POST clock/in or clock/out.
                $request->session()->put('url.intended', route('employee.clock'));

                return redirect()
                    ->route('login')
                    ->with('error', __('clock.session_expired'));
            }

            return redirect()
                ->route('login')
                ->with('error', __('auth.session_expired'));
        });
    })->create();
