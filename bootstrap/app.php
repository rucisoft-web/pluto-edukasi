<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/masuk');
        $middleware->redirectUsersTo('/app');
        $middleware->trustProxies(at: '*');
        $middleware->prepend(\App\Http\Middleware\RequestId::class);
        $middleware->validateCsrfTokens(except: ['api/v1/*']);
        $middleware->alias([
            'bearer' => \App\Http\Middleware\BearerToken::class,
            'portal' => \App\Http\Middleware\Portal::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());
        // Envelope galat {code, message, request_id} (Bab 17)
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*') && ! $request->expectsJson()) {
                return null;
            }
            $rid = app()->bound('request_id') ? app('request_id') : null;
            if ($e instanceof ValidationException) {
                return response()->json(['code' => 'VALIDATION_FAILED', 'message' => collect($e->errors())->flatten()->first() ?? 'Data tidak valid.', 'request_id' => $rid, 'errors' => $e->errors()], 422);
            }
            if ($e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
                return response()->json(['code' => 'NOT_FOUND', 'message' => 'Data tidak ditemukan.', 'request_id' => $rid], 404);
            }
            if ($e instanceof \Illuminate\Auth\AuthenticationException) {
                return response()->json(['code' => 'UNAUTHENTICATED', 'message' => 'Silakan masuk.', 'request_id' => $rid], 401);
            }
            if ($e instanceof \Illuminate\Session\TokenMismatchException) {
                return response()->json(['code' => 'CSRF', 'message' => 'Sesi kedaluwarsa. Muat ulang halaman.', 'request_id' => $rid], 419);
            }
            if ($e instanceof HttpExceptionInterface) {
                $st = $e->getStatusCode();
                $code = match ($st) { 401 => 'UNAUTHENTICATED', 403 => 'FORBIDDEN', 404 => 'NOT_FOUND', 409 => 'CONFLICT', 410 => 'EXPIRED', 422 => 'UNPROCESSABLE', 429 => 'RATE_LIMITED', default => 'ERROR' };
                $msg = $e->getMessage() ?: match ($st) { 404 => 'Data tidak ditemukan.', 403 => 'Akses ditolak.', 429 => 'Terlalu banyak permintaan. Coba lagi sebentar.', default => 'Permintaan tidak dapat diproses.' };
                return response()->json(['code' => $code, 'message' => $msg, 'request_id' => $rid], $st, $e->getHeaders());
            }
            if (config('app.debug')) {
                return null;
            }
            return response()->json(['code' => 'SERVER_ERROR', 'message' => 'Terjadi kesalahan pada server.', 'request_id' => $rid], 500);
        });
    })->create();
