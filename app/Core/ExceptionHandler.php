<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Traduce excepciones a respuestas HTTP.
 *
 * Mantiene el mismo contrato de errores que exponia Laravel (404 para
 * modelo no encontrado, 422 con errores por campo, 401/403, 500 genericos)
 * para que el frontend no tenga que cambiar su manejo de errores.
 *
 * Con APP_DEBUG=false nunca se filtra el mensaje interno de un error 500:
 * se registra en el log y al cliente se le devuelve un texto neutro.
 */
final class ExceptionHandler
{
    public static function render(Throwable $e, Request $request): Response
    {
        $debug = (bool) Config::get('app.debug', false);

        if ($e instanceof ValidationException) {
            return Response::error($e->getMessage(), 422, $e->errors());
        }

        if ($e instanceof ModelNotFoundException) {
            return Response::error($e->getMessage(), 404);
        }

        if ($e instanceof HttpException) {
            $response = Response::error($e->getMessage(), $e->statusCode());

            return $response->withHeaders($e->headers());
        }

        // Cualquier otra cosa es un fallo no previsto: se registra completo.
        Logger::exception($e, [
            'method' => $request->method(),
            'path' => $request->path(),
            'user_id' => $request->user()?->getKey(),
            'ip' => $request->ip(),
        ]);

        if (!$request->expectsJson()) {
            return self::renderHtml($e, $debug);
        }

        if ($debug) {
            return Response::json([
                'success' => false,
                'message' => $e->getMessage(),
                'exception' => $e::class,
                'file' => $e->getFile() . ':' . $e->getLine(),
                'trace' => array_slice(explode("\n", $e->getTraceAsString()), 0, 20),
            ], 500);
        }

        return Response::error('Error interno del servidor.', 500);
    }

    private static function renderHtml(Throwable $e, bool $debug): Response
    {
        if (!$debug) {
            return Response::html(
                '<!doctype html><html lang="es"><head><meta charset="utf-8">'
                . '<title>Error del servidor</title></head><body>'
                . '<h1>Error del servidor</h1>'
                . '<p>Ocurrio un error inesperado. El equipo tecnico ya tiene el registro.</p>'
                . '</body></html>',
                500
            );
        }

        $escape = static fn (string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

        return Response::html(
            '<!doctype html><html lang="es"><head><meta charset="utf-8">'
            . '<title>' . $escape($e::class) . '</title>'
            . '<style>body{font-family:ui-monospace,monospace;background:#0f172a;color:#e2e8f0;padding:2rem;line-height:1.6}'
            . 'h1{color:#f87171}pre{background:#1e293b;padding:1rem;border-radius:.5rem;overflow:auto}</style>'
            . '</head><body>'
            . '<h1>' . $escape($e::class) . '</h1>'
            . '<p>' . $escape($e->getMessage()) . '</p>'
            . '<p><strong>' . $escape($e->getFile()) . ':' . $e->getLine() . '</strong></p>'
            . '<pre>' . $escape($e->getTraceAsString()) . '</pre>'
            . '</body></html>',
            500
        );
    }

    /**
     * Convierte los errores de PHP (warnings, notices) en excepciones y
     * captura los fatales, para que nada se pierda en silencio ni se
     * imprima a medias dentro de una respuesta JSON.
     */
    public static function register(): void
    {
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if ((error_reporting() & $severity) === 0) {
                return false;
            }

            throw new \ErrorException($message, 0, $severity, $file, $line);
        });

        register_shutdown_function(static function (): void {
            $error = error_get_last();

            if ($error === null || !in_array($error['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
                return;
            }

            Logger::error('Error fatal de PHP', [
                'message' => $error['message'],
                'file' => $error['file'] . ':' . $error['line'],
            ]);

            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: application/json; charset=utf-8');
                echo json_encode([
                    'success' => false,
                    'message' => (bool) Config::get('app.debug', false)
                        ? $error['message']
                        : 'Error interno del servidor.',
                ], JSON_UNESCAPED_UNICODE);
            }
        });
    }
}
