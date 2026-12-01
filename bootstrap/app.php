<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\AuditAdminAction;
use App\Http\Middleware\ContentSecurityPolicy;
use App\Http\Middleware\EnsureAdminPermission;
use App\Http\Middleware\PreventHtmlCaching;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Behind a TLS-terminating proxy (Render, Laravel Cloud, Cloudflare) the app only sees plain
        // HTTP unless the proxy is trusted: cookies would not be marked Secure and generated URLs
        // would be http://. Set TRUSTED_PROXIES to "*" (all hops are your own infrastructure) or a
        // comma-separated list of proxy IPs/CIDRs. Unset = forwarded headers are ignored.
        $trusted = trim((string) env('TRUSTED_PROXIES', ''));
        if ($trusted !== '') {
            $middleware->trustProxies(at: $trusted === '*' ? '*' : array_map('trim', explode(',', $trusted)));
        }

        $middleware->web(append: [
            ContentSecurityPolicy::class,
            PreventHtmlCaching::class,
        ]);

        $middleware->alias([
            'admin' => AdminMiddleware::class,
            'admin.audit' => AuditAdminAction::class,
            'admin.permission' => EnsureAdminPermission::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
