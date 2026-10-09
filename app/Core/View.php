<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;
use Throwable;

/**
 * Motor de plantillas basado en PHP puro.
 *
 * Las vistas son archivos .php bajo views/. Soportan herencia de
 * plantilla (extend/section) e inclusion de parciales, que es lo que
 * permite reconstruir en servidor los componentes que antes eran React
 * sin introducir un lenguaje de plantillas aparte.
 *
 * Todo lo que se imprime con $this->e() va escapado; es la defensa contra
 * XSS en datos que vienen de la base de datos (nombres de votantes,
 * observaciones de actas).
 */
final class View
{
    /** @var array<string, string> contenido ya renderizado por seccion */
    private array $sections = [];

    /** @var list<string> pila de secciones abiertas */
    private array $sectionStack = [];

    private ?string $layout = null;

    /** @var array<string, mixed> datos compartidos por todas las vistas */
    private static array $shared = [];

    private function __construct(
        private readonly string $viewPath
    ) {
    }

    public static function make(?string $viewPath = null): self
    {
        return new self($viewPath ?? (string) Config::get('view.path', dirname(__DIR__, 2) . '/views'));
    }

    /** Datos disponibles en todas las vistas (usuario actual, nombre de la app). */
    public static function share(string $key, mixed $value): void
    {
        self::$shared[$key] = $value;
    }

    /**
     * Renderiza una vista y devuelve el HTML.
     *
     * @param array<string, mixed> $data
     */
    public static function render(string $template, array $data = []): string
    {
        return self::make()->renderTemplate($template, $data);
    }

    /** @param array<string, mixed> $data */
    public function renderTemplate(string $template, array $data = []): string
    {
        $content = $this->evaluate($template, array_merge(self::$shared, $data));

        // Si la vista declaro una plantilla padre, su salida se guarda como
        // la seccion 'content' y se renderiza el padre.
        while ($this->layout !== null) {
            $layout = $this->layout;
            $this->layout = null;
            $this->sections['content'] ??= $content;
            $content = $this->evaluate($layout, array_merge(self::$shared, $data));
        }

        return $content;
    }

    /** @param array<string, mixed> $data */
    private function evaluate(string $template, array $data): string
    {
        $file = $this->resolve($template);

        $level = ob_get_level();
        ob_start();

        try {
            // extract() dentro de un metodo: las variables quedan locales a
            // esta llamada y no contaminan otras vistas.
            extract($data, EXTR_SKIP);
            require $file;
        } catch (Throwable $e) {
            while (ob_get_level() > $level) {
                ob_end_clean();
            }

            throw $e;
        }

        return (string) ob_get_clean();
    }

    private function resolve(string $template): string
    {
        $relative = str_replace(['.', '\\'], '/', $template);
        $relative = ltrim($relative, '/');

        // Se rechaza cualquier intento de salir del directorio de vistas.
        if (str_contains($relative, '..')) {
            throw new RuntimeException("Nombre de vista no valido: {$template}");
        }

        $file = $this->viewPath . '/' . $relative . '.php';

        if (!is_file($file)) {
            throw new RuntimeException("Vista no encontrada: {$template} ({$file})");
        }

        return $file;
    }

    // -----------------------------------------------------------------
    // API disponible dentro de las plantillas
    // -----------------------------------------------------------------

    /** Declara la plantilla padre de la vista actual. */
    public function extend(string $layout): void
    {
        $this->layout = $layout;
    }

    /** Abre una seccion; su contenido se captura hasta endSection(). */
    public function section(string $name): void
    {
        $this->sectionStack[] = $name;
        ob_start();
    }

    public function endSection(): void
    {
        $name = array_pop($this->sectionStack);

        if ($name === null) {
            throw new RuntimeException('endSection() sin section() previa.');
        }

        $this->sections[$name] = (string) ob_get_clean();
    }

    /** Imprime una seccion ya capturada (o el valor por omision). */
    public function yieldSection(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    public function hasSection(string $name): bool
    {
        return isset($this->sections[$name]);
    }

    /**
     * Incluye un parcial (componente) con sus propios datos.
     *
     * @param array<string, mixed> $data
     */
    public function include(string $template, array $data = []): string
    {
        return $this->evaluate($template, array_merge(self::$shared, $data));
    }

    /** Escapa texto para insertarlo en HTML. */
    public function e(mixed $value): string
    {
        if ($value === null || is_bool($value) || is_array($value)) {
            $value = $value === null ? '' : json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Serializa datos para incrustarlos en un <script>. Escapa las
     * secuencias que podrian cerrar la etiqueta y romper el contexto.
     */
    public function json(mixed $value): string
    {
        $encoded = (string) json_encode(
            $value,
            JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
        );

        return $encoded;
    }

    /** Formatea un monto en pesos colombianos. */
    public function money(mixed $value): string
    {
        return '$' . number_format((float) $value, 0, ',', '.');
    }

    /** Formatea una fecha para mostrarla al usuario. */
    public function date(mixed $value, string $format = 'd/m/Y'): string
    {
        if ($value instanceof \DateTimeInterface) {
            return $value->format($format);
        }

        if (!is_string($value) || trim($value) === '') {
            return '';
        }

        return Dates::parse($value)?->format($format) ?? '';
    }
}
