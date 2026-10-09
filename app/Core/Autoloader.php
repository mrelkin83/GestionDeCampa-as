<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Autoloader PSR-4 propio.
 *
 * El proyecto usa Composer solo para librerias puntuales (dompdf,
 * PhpSpreadsheet). El codigo propio se carga con este autoloader, de forma
 * que la aplicacion arranca aunque vendor/ no exista todavia -util en
 * despliegues donde Composer no esta instalado y para los tests del nucleo.
 */
final class Autoloader
{
    /** @var array<string, string> prefijo de namespace => directorio base */
    private array $prefixes = [];

    /** @var list<string> archivos cargados siempre (helpers) */
    private array $files = [];

    public function addNamespace(string $prefix, string $baseDir): self
    {
        $prefix = trim($prefix, '\\') . '\\';
        $this->prefixes[$prefix] = rtrim($baseDir, '/\\') . DIRECTORY_SEPARATOR;

        return $this;
    }

    public function addFile(string $path): self
    {
        $this->files[] = $path;

        return $this;
    }

    public function register(): self
    {
        spl_autoload_register([$this, 'load']);

        foreach ($this->files as $file) {
            if (is_file($file)) {
                require_once $file;
            }
        }

        return $this;
    }

    public function load(string $class): bool
    {
        foreach ($this->prefixes as $prefix => $baseDir) {
            if (!str_starts_with($class, $prefix)) {
                continue;
            }

            $relative = substr($class, strlen($prefix));
            $file = $baseDir . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';

            if (is_file($file)) {
                require_once $file;

                return true;
            }
        }

        return false;
    }
}
