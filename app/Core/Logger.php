<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Registro de eventos en archivo, con rotacion diaria.
 *
 * Deliberadamente sin dependencias: escribe lineas JSON en
 * storage/logs/app-AAAA-MM-DD.log, que son faciles de leer con grep y de
 * ingerir por cualquier herramienta de monitoreo.
 */
final class Logger
{
    private static ?string $directory = null;

    public static function setDirectory(string $path): void
    {
        self::$directory = rtrim($path, '/\\');
    }

    private static function directory(): string
    {
        self::$directory ??= dirname(__DIR__, 2) . '/storage/logs';

        if (!is_dir(self::$directory)) {
            @mkdir(self::$directory, 0775, true);
        }

        return self::$directory;
    }

    /** @param array<string, mixed> $context */
    public static function log(string $level, string $message, array $context = []): void
    {
        $entry = [
            'time' => Dates::now()->format('Y-m-d H:i:s.v'),
            'level' => strtoupper($level),
            'message' => $message,
        ];

        if ($context !== []) {
            $entry['context'] = self::redact($context);
        }

        $line = json_encode($entry, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $file = self::directory() . '/app-' . Dates::today() . '.log';

        // LOCK_EX evita lineas entremezcladas cuando varios procesos
        // escriben a la vez (php-fpm con varios workers).
        @file_put_contents($file, $line . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /**
     * Enmascara credenciales y datos personales sensibles antes de
     * escribirlos. Un log no es lugar para contrasenas ni tokens, y la
     * cedula de un votante es dato personal protegido.
     *
     * @param array<string, mixed> $context
     * @return array<string, mixed>
     */
    private static function redact(array $context): array
    {
        $sensitive = [
            'password', 'password_confirmation', 'current_password', 'new_password',
            'token', 'access_token', 'auth_token', 'ws_token', 'secret', 'authorization',
            'api_key', 'auth_token_twilio', 'documento', 'document_number', 'cedula',
        ];

        $clean = [];

        foreach ($context as $key => $value) {
            if (in_array(strtolower((string) $key), $sensitive, true)) {
                $clean[$key] = '[OCULTO]';

                continue;
            }

            $clean[$key] = is_array($value) ? self::redact($value) : $value;
        }

        return $clean;
    }

    /** @param array<string, mixed> $context */
    public static function info(string $message, array $context = []): void
    {
        self::log('info', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function warning(string $message, array $context = []): void
    {
        self::log('warning', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function error(string $message, array $context = []): void
    {
        self::log('error', $message, $context);
    }

    /** @param array<string, mixed> $context */
    public static function debug(string $message, array $context = []): void
    {
        if ((bool) Config::get('app.debug', false)) {
            self::log('debug', $message, $context);
        }
    }

    /** @param array<string, mixed> $context */
    public static function exception(Throwable $e, array $context = []): void
    {
        self::log('error', $e->getMessage(), $context + [
            'exception' => $e::class,
            'file' => $e->getFile() . ':' . $e->getLine(),
            'trace' => array_slice(explode("\n", $e->getTraceAsString()), 0, 15),
        ]);
    }
}
