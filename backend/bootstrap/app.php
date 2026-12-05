<?php

use App\Http\Middleware\EnsureActiveAccount;
use App\Http\Middleware\EnsureAuthDevice;
use App\Http\Middleware\PresentOfficeResourceUrls;
use App\Http\Middleware\RequestContext;
use App\Support\Http\ApiResponse;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

$application = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: function (): void {
            Route::middleware(['web', PresentOfficeResourceUrls::class])
                ->prefix('api/office/v1')
                ->name('office.v1.')
                ->group(__DIR__.'/../routes/office-api.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trimStrings(except: ['request_key']);
        $middleware->append(RequestContext::class);
        $middleware->web(append: [EnsureActiveAccount::class]);
        $middleware->redirectGuestsTo(fn (Request $request): ?string => $request->is('api/*') ? null : '/');
        $middleware->alias(['active' => EnsureActiveAccount::class, 'auth.device' => EnsureAuthDevice::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        $exceptions->render(function (Throwable $exception, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return ApiResponse::exception($exception, $request);
            }

            return null;
        });
    })->create();

// Laravel otherwise treats drive-letter cache paths as relative to the app.
// Register only rooted drive prefixes; C:relative keeps its relative meaning.
if (PHP_OS_FAMILY === 'Windows') {
    foreach ([...range('A', 'Z'), ...range('a', 'z')] as $cacheDrive) {
        $application->addAbsoluteCachePathPrefix($cacheDrive.':/');
        $application->addAbsoluteCachePathPrefix($cacheDrive.':\\');
    }
}

return $application;
