<?php

use App\Accounts\AccountException;
use App\Api\Problem;
use App\Http\Middleware\ContentSecurityPolicy;
use App\Http\Middleware\EnsureAccountActive;
use App\Http\Middleware\NoStoreWhenSignedIn;
use App\Http\Middleware\RequireAccess;
use App\Http\Middleware\RequireModule;
use App\Http\Middleware\SetLocale;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/ric/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo(fn () => route('sign-in'));
        $middleware->redirectUsersTo(fn () => route('home'));
        $middleware->alias(['active' => EnsureAccountActive::class, 'access' => RequireAccess::class]);
        // The interface's language for every web page (WS-005); the API answers in data, not prose.
        $middleware->appendToGroup('web', SetLocale::class);
        // An experimental module the installation does not offer answers 404 (MODULES.md, roadmap R1 hardening).
        $middleware->appendToGroup('web', RequireModule::class);
        // A page sent to a signed-in account is not kept by the browser, so Back shows nothing after a timeout or Log out.
        $middleware->appendToGroup('web', NoStoreWhenSignedIn::class);
        // Every HTML page's Content-Security-Policy and Permissions-Policy (audit of 4 December 2026).
        $middleware->appendToGroup('web', ContentSecurityPolicy::class);
        $middleware->appendToGroup('api', RequireModule::class);
        // Before sign-in and any rate limit (which come after sign-in), so a module that is not offered answers 404 at once,
        // never a sign-in redirect or 429, which would show the address exists (ModulesTest, after the outside source
        // review of 4 December 2026).
        $middleware->prependToPriorityList(AuthenticatesRequests::class, RequireModule::class);
        // PayFast's notification comes from PayFast, with no CSRF token; the shop verifies it (roadmap phase 19a). A SWORD
        // deposit comes from Archivematica, signed in with an API key on each request (phase 15d).
        // A SPARQL query is posted from anywhere, as the protocol allows; it reads only published data (phase 16e).
        $middleware->validateCsrfTokens(except: ['shop/payfast/notify', 'sword/*', 'sparql', 'api/ric/v1/sparql']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // A refusal of the account rules (the demonstration account among them) goes back to the form with its reason.
        $exceptions->render(fn (AccountException $e, Request $request) => $request->is('api/*') || $request->expectsJson()
            ? null : back()->withInput($request->except('password', 'password_confirmation', 'current_password'))->withErrors(['account' => $e->getMessage()]));
        // The OpenRiC API answers every error as RFC 7807 problem details (Core Discovery 0.6.0, section 4).
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/ric/*') && ! $request->is('api/ric')) {
                return null;
            }
            $status = $e instanceof HttpExceptionInterface ? $e->getStatusCode() : 500;
            $detail = match (true) {
                $status === 404 => 'There is nothing at '.$request->path().'.',
                $status === 405 => 'The OpenRiC read API takes GET only.',
                $status === 429 => 'Too many requests; try again after the time Retry-After gives.',
                default => $status >= 500 ? 'The server could not answer.' : $e->getMessage(),
            };

            return Problem::response($request, $status, $detail, $e instanceof HttpExceptionInterface ? $e->getHeaders() : []);
        });
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
