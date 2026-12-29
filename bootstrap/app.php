<?php

use App\Http\Middleware\ConfigurarSesion;
use App\Http\Middleware\ValidarSesion;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Session\Middleware\StartSession;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(prepend: [ConfigurarSesion::class], append: [ValidarSesion::class]);
        $middleware->appendToPriorityList(StartSession::class, ValidarSesion::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Los formularios muestran este mensaje tal cual. Un motivo propio del 403 se conserva.
        $exceptions->respond(function (Response $respuesta, Throwable $e) {
            $codigo = $respuesta->getStatusCode();
            if (! $respuesta instanceof JsonResponse || ! ($e instanceof HttpExceptionInterface || ($codigo === 500 && ! config('app.debug')))) {
                return $respuesta;
            }
            $espera = (int) $respuesta->headers->get('Retry-After');
            $mensaje = match ($codigo) {
                403 => in_array($e->getMessage(), ['', 'This action is unauthorized.'], true) ? 'No tienes permiso para hacer esto.' : null,
                404 => 'No se encontró lo que buscas. Actualiza la página.',
                419 => 'La página venció. Actualízala e inténtalo de nuevo.',
                429 => 'Demasiados intentos. '.($espera > 0 ? "Espera $espera ".($espera === 1 ? 'segundo.' : 'segundos.') : 'Espera un momento.'),
                500 => 'Algo falló. Inténtalo de nuevo en unos minutos.',
                503 => 'Estamos actualizando la aplicación. Inténtalo en unos minutos.',
                default => null,
            };

            return $mensaje === null ? $respuesta : $respuesta->setData(['message' => $mensaje] + $respuesta->getData(true));
        });
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'new_password', 'new_password_confirmation', 'token', 'clave_zip']);
    })->create();
