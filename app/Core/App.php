<?php

declare(strict_types=1);

namespace App\Core;

use Throwable;

/**
 * Nucleo de la aplicacion: arranca el entorno y atiende la peticion.
 *
 * Es el unico punto donde se ensamblan las piezas (entorno,
 * configuracion, autoload, middleware y rutas), de forma que index.php se
 * limita a delegar aqui.
 */
final class App
{
    private static ?self $instance = null;

    private Router $router;

    private function __construct(
        private readonly string $basePath
    ) {
        $this->router = new Router();
    }

    public static function boot(string $basePath): self
    {
        if (self::$instance instanceof self) {
            return self::$instance;
        }

        $app = new self(rtrim($basePath, '/\\'));
        self::$instance = $app;

        $app->loadComposer();
        $app->loadEnvironment();
        $app->loadConfiguration();
        $app->configureErrorHandling();
        $app->configurePhp();
        $app->registerMiddleware();
        $app->loadRoutes();

        return $app;
    }

    public static function instance(): self
    {
        if (!self::$instance instanceof self) {
            throw new \RuntimeException('La aplicacion no ha sido arrancada.');
        }

        return self::$instance;
    }

    public function basePath(string $relative = ''): string
    {
        return $relative === '' ? $this->basePath : $this->basePath . '/' . ltrim($relative, '/');
    }

    public function storagePath(string $relative = ''): string
    {
        return $this->basePath('storage' . ($relative === '' ? '' : '/' . ltrim($relative, '/')));
    }

    public function router(): Router
    {
        return $this->router;
    }

    /**
     * Carga el autoloader de Composer si existe.
     *
     * Composer es opcional: solo aporta dompdf y PhpSpreadsheet para
     * los reportes. index.php ya lo carga antes de arrancar; esto
     * cubre a quien arranca el nucleo por su cuenta, como las pruebas
     * o un proceso de consola.
     */
    private function loadComposer(): void
    {
        $autoload = $this->basePath . '/vendor/autoload.php';

        if (is_file($autoload)) {
            require_once $autoload;
        }
    }

    private function loadEnvironment(): void
    {
        Env::load($this->basePath('.env'));
    }

    private function loadConfiguration(): void
    {
        Config::loadDirectory($this->basePath('config'));
        Config::set('view.path', $this->basePath('views'));
        Logger::setDirectory($this->storagePath('logs'));
    }

    private function configureErrorHandling(): void
    {
        $debug = (bool) Config::get('app.debug', false);

        // En produccion no se muestra nada por pantalla: los errores van al
        // log. Mostrar un stack trace revela rutas y estructura interna.
        ini_set('display_errors', $debug ? '1' : '0');
        ini_set('log_errors', '1');
        error_reporting($debug ? E_ALL : E_ALL & ~E_DEPRECATED & ~E_STRICT);

        ExceptionHandler::register();
    }

    private function configurePhp(): void
    {
        date_default_timezone_set((string) Config::get('app.timezone', 'America/Bogota'));
        mb_internal_encoding('UTF-8');
        setlocale(LC_NUMERIC, 'C');
    }

    private function registerMiddleware(): void
    {
        /** @var array<string, class-string> $aliases */
        $aliases = (array) Config::get('app.middleware', []);
        $this->router->registerMiddleware($aliases);
    }

    private function loadRoutes(): void
    {
        $router = $this->router;

        foreach (['api', 'web'] as $file) {
            $path = $this->basePath('routes/' . $file . '.php');

            if (is_file($path)) {
                // Las rutas se declaran con $router disponible en su ambito.
                require $path;
            }
        }

        // Modulos activables (MODULOS_ACTIVOS): una ruta de un modulo inactivo no existe (404). Se evalua en cada
        // peticion contra la configuracion vigente.
        $router->filtrarRutas(static fn (string $uri): bool => \App\Support\Modulos::rutaActiva($uri));
    }

    public function handle(Request $request): Response
    {
        Request::fijarActual($request);

        try {
            return $this->router->dispatch($request);
        } catch (Throwable $e) {
            return ExceptionHandler::render($e, $request);
        }
    }

    public function run(): void
    {
        $request = Request::capture();
        $response = $this->handle($request);
        $response->send();
    }

    /** Solo para los tests: permite rearrancar con otra configuracion. */
    public static function reset(): void
    {
        self::$instance = null;
    }
}
