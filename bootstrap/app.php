<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();

        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);

        $middleware->appendToGroup('web', [
            \App\Http\Middleware\SyncWorkspaceContext::class,
            \App\Http\Middleware\SyncProjectContext::class,
        ]);

        // Datatable AJAX uses the stateful API; keep workspace/project sticky there too.
        $middleware->appendToGroup('api', [
            \App\Http\Middleware\SyncWorkspaceContext::class,
            \App\Http\Middleware\SyncProjectContext::class,
        ]);

        $middleware->alias([
            'auth' => \App\Http\Middleware\Authenticate::class,
            'auth.basic' => \Illuminate\Auth\Middleware\AuthenticateWithBasicAuth::class,
            'auth.session' => \Illuminate\Session\Middleware\AuthenticateSession::class,
            'cache.headers' => \Illuminate\Http\Middleware\SetCacheHeaders::class,
            'can' => \Illuminate\Auth\Middleware\Authorize::class,
            'entity.access' => \App\Http\Middleware\AuthorizeEntityAccess::class,
            'api.ability' => \App\Http\Middleware\EnforceApiTokenAbility::class,
            'mcp.channel' => \App\Http\Middleware\MarkMcpChannel::class,
            'not.guest' => \App\Http\Middleware\EnsureNotGuest::class,
            'super.admin' => \App\Http\Middleware\EnsureSuperAdmin::class,
            'guest' => \App\Http\Middleware\RedirectIfAuthenticated::class,
            'password.confirm' => \Illuminate\Auth\Middleware\RequirePassword::class,
            'signed' => \App\Http\Middleware\ValidateSignature::class,
            'verified' => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
