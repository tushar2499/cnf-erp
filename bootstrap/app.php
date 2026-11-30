<?php

use App\Http\Middleware\AddAuditInfoToTables;
use App\Http\Middleware\AuthenticateImportRequest;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureBranchSelected;
use App\Http\Middleware\EnsureCompanyAccess;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\SetActiveCompany;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->api(prepend: [
            ForceJsonResponse::class,
        ]);

        $middleware->redirectUsersTo(fn () => route('company.select'));
        $middleware->web(append: [
            SetActiveCompany::class,
            AddAuditInfoToTables::class,
        ]);
        $middleware->alias([
            'company'         => EnsureCompanyAccess::class,
            'admin'           => EnsureAdmin::class,
            'branch.selected' => EnsureBranchSelected::class,
            'import.auth'     => AuthenticateImportRequest::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->respond(function (Response $response) {
            if ($response->getStatusCode() === 419 && ! request()->expectsJson()) {
                return redirect()->guest(route('login'));
            }

            return $response;
        });
    })->create();
