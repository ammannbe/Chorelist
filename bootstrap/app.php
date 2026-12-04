<?php

use App\Http\Middleware\EnsureEntitlementAccess;
use App\Http\Middleware\RestrictLocalLogin;
use App\Http\Middleware\RestrictLocalRegistration;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // EnsureEntitlementAccess: ENTITLEMENTS_DRIVER=account-manager blocks users whose access was blocked in the AccountManager.
        $middleware->web(append: [SetLocale::class, RestrictLocalLogin::class, RestrictLocalRegistration::class, EnsureEntitlementAccess::class]);
        // Changing or resetting the password ends the other sessions.
        $middleware->authenticateSessions();
        // One-click unsubscribe of the announcement mails (List-Unsubscribe-Post, RFC 8058) and the buttons of the reminder
        // notifications: signed URL instead of CSRF.
        $middleware->validateCsrfTokens(except: ['announcements/unsubscribe/*', 'push-actions/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
