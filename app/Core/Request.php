<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Peticion HTTP entrante.
 *
 * Unifica el acceso a query string, cuerpo (form-urlencoded, multipart o
 * JSON) y parametros de ruta, de forma que los controladores migrados
 * siguen leyendo los datos con input()/all()/query() como antes.
 */
final class Request
{
    /** @var array<string, mixed> */
    private array $queryParams;

    /** @var array<string, mixed> */
    private array $bodyParams;

    /** @var array<string, string> */
    private array $headers;

    /** @var array<string, mixed> */
    private array $routeParams = [];

    /** @var array<string, mixed> */
    private array $files;

    private ?Model $user = null;

    /** Peticion que se esta atendiendo (la fija App::handle). Sirve a la auditoria. */
    private static ?self $actual = null;

    private function __construct(
        private readonly string $method,
        private readonly string $path,
        array $queryParams,
        array $bodyParams,
        array $headers,
        array $files,
        private readonly string $rawBody
    ) {
        $this->queryParams = $queryParams;
        $this->bodyParams = $bodyParams;
        $this->headers = $headers;
        $this->files = $files;
    }

    public static function capture(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($uri, PHP_URL_PATH);
        $path = is_string($path) ? $path : '/';
        $path = '/' . trim(rawurldecode($path), '/');

        $raw = (string) file_get_contents('php://input');
        $headers = self::captureHeaders();
        $body = $_POST;

        // Cuerpo JSON: es como habla el frontend (fetch con
        // Content-Type: application/json), que PHP no puebla en $_POST.
        $contentType = strtolower($headers['content-type'] ?? '');

        if ($raw !== '' && str_contains($contentType, 'application/json')) {
            $decoded = json_decode($raw, true);

            if (is_array($decoded)) {
                $body = $decoded;
            }
        }

        // PUT/PATCH/DELETE con form-urlencoded tampoco llegan a $_POST.
        if ($body === [] && $raw !== '' && str_contains($contentType, 'application/x-www-form-urlencoded')) {
            parse_str($raw, $parsed);
            $body = $parsed;
        }

        // Method spoofing para formularios HTML, que solo saben GET/POST.
        if ($method === 'POST' && isset($body['_method'])) {
            $spoofed = strtoupper((string) $body['_method']);

            if (in_array($spoofed, ['PUT', 'PATCH', 'DELETE'], true)) {
                $method = $spoofed;
            }
        }

        return new self($method, $path, $_GET, $body, $headers, $_FILES, $raw);
    }

    /** @return array<string, string> */
    private static function captureHeaders(): array
    {
        $headers = [];

        foreach ($_SERVER as $key => $value) {
            if (str_starts_with((string) $key, 'HTTP_')) {
                $name = strtolower(str_replace('_', '-', substr((string) $key, 5)));
                $headers[$name] = (string) $value;
            }
        }

        foreach (['CONTENT_TYPE' => 'content-type', 'CONTENT_LENGTH' => 'content-length'] as $server => $name) {
            if (isset($_SERVER[$server])) {
                $headers[$name] = (string) $_SERVER[$server];
            }
        }

        // Apache (mod_php y proxy_fcgi) no expone Authorization como
        // HTTP_AUTHORIZATION salvo con CGIPassAuth; tras una reescritura del
        // .htaccess llega como REDIRECT_HTTP_AUTHORIZATION. Sin esto, todo
        // Bearer token responde 401 detras de Apache.
        if (!isset($headers['authorization'])) {
            $authorization = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? null;

            if ($authorization === null && function_exists('getallheaders')) {
                foreach ((array) getallheaders() as $name => $value) {
                    if (strtolower((string) $name) === 'authorization') {
                        $authorization = $value;
                        break;
                    }
                }
            }

            if (is_string($authorization) && $authorization !== '') {
                $headers['authorization'] = $authorization;
            }
        }

        return $headers;
    }

    /**
     * Construye una peticion a mano. Lo usan los tests para ejercitar
     * controladores sin servidor web.
     *
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, string> $headers
     */
    public static function create(
        string $method,
        string $path,
        array $query = [],
        array $body = [],
        array $headers = [],
        array $files = []
    ): self {
        $normalized = [];

        foreach ($headers as $key => $value) {
            $normalized[strtolower($key)] = $value;
        }

        return new self(
            strtoupper($method),
            '/' . trim($path, '/'),
            $query,
            $body,
            $normalized,
            $files,
            $body === [] ? '' : (string) json_encode($body)
        );
    }

    /** Peticion en curso, o null en consola (trabajador, scripts). */
    public static function actual(): ?self
    {
        return self::$actual;
    }

    public static function fijarActual(?self $peticion): void
    {
        self::$actual = $peticion;
    }

    public function method(): string
    {
        return $this->method;
    }

    public function path(): string
    {
        return $this->path;
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }

    public function rawBody(): string
    {
        return $this->rawBody;
    }

    // -----------------------------------------------------------------
    // Entrada
    // -----------------------------------------------------------------

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->bodyParams[$key] ?? $this->queryParams[$key] ?? $default;
    }

    public function query(string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->queryParams;
        }

        return $this->queryParams[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        return array_merge($this->queryParams, $this->bodyParams, $this->routeParams);
    }

    /**
     * @param list<string> $keys
     * @return array<string, mixed>
     */
    public function only(array $keys): array
    {
        $all = $this->all();
        $result = [];

        foreach ($keys as $key) {
            if (array_key_exists($key, $all)) {
                $result[$key] = $all[$key];
            }
        }

        return $result;
    }

    /**
     * @param list<string> $keys
     * @return array<string, mixed>
     */
    public function except(array $keys): array
    {
        return array_diff_key($this->all(), array_flip($keys));
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->all());
    }

    public function filled(string $key): bool
    {
        $value = $this->input($key);

        return $value !== null && $value !== '' && $value !== [];
    }

    /** Lee un entero saneado (paginacion, ids en query string). */
    public function integer(string $key, int $default = 0): int
    {
        $value = $this->input($key);

        return is_numeric($value) ? (int) $value : $default;
    }

    public function boolean(string $key, bool $default = false): bool
    {
        $value = $this->input($key);

        if ($value === null) {
            return $default;
        }

        return filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? $default;
    }

    public function string(string $key, string $default = ''): string
    {
        $value = $this->input($key);

        return is_scalar($value) ? trim((string) $value) : $default;
    }

    // -----------------------------------------------------------------
    // Parametros de ruta
    // -----------------------------------------------------------------

    /** @param array<string, mixed> $params */
    public function setRouteParams(array $params): void
    {
        $this->routeParams = $params;
    }

    public function route(string $key, mixed $default = null): mixed
    {
        return $this->routeParams[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function routeParams(): array
    {
        return $this->routeParams;
    }

    // -----------------------------------------------------------------
    // Cabeceras, cliente y archivos
    // -----------------------------------------------------------------

    public function header(string $name, ?string $default = null): ?string
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    public function bearerToken(): ?string
    {
        $header = $this->header('authorization');

        if ($header === null) {
            return null;
        }

        if (preg_match('/^Bearer\s+(.+)$/i', trim($header), $matches) === 1) {
            return trim($matches[1]);
        }

        return null;
    }

    public function ip(): string
    {
        // No se confia en X-Forwarded-For salvo que la app declare proxies:
        // es una cabecera que el cliente puede falsificar, y de la IP
        // depende el registro de auditoria de login.
        $trusted = array_values(array_filter(
            array_map('trim', (array) Config::get('app.trusted_proxies', [])),
            static fn (string $p): bool => $p !== ''
        ));
        $remote = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        if ($trusted === [] || !self::ipEnLista($remote, $trusted)) {
            return $remote;
        }

        $forwarded = $this->header('x-forwarded-for');

        if ($forwarded === null || trim($forwarded) === '') {
            return $remote;
        }

        // De derecha a izquierda: cada proxy de confianza agrega al cliente que
        // le hablo al final de la lista. La primera IP que NO es de confianza
        // es el cliente real; lo que haya a su izquierda lo puede inventar el
        // cliente y se ignora. Una entrada invalida corta el recorrido.
        $cadena = array_map('trim', explode(',', $forwarded));
        $cliente = $remote;

        for ($i = count($cadena) - 1; $i >= 0; --$i) {
            $ip = $cadena[$i];

            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                return $cliente;
            }

            $cliente = $ip;

            if (!self::ipEnLista($ip, $trusted)) {
                return $ip;
            }
        }

        return $cliente;
    }

    /**
     * @param list<string> $lista IPs o rangos CIDR
     */
    private static function ipEnLista(string $ip, array $lista): bool
    {
        foreach ($lista as $item) {
            if ($item === $ip) {
                return true;
            }

            if (!str_contains($item, '/')) {
                continue;
            }

            [$red, $bits] = explode('/', $item, 2);
            $a = @inet_pton($ip);
            $r = @inet_pton($red);

            if ($a === false || $r === false || strlen($a) !== strlen($r) || !ctype_digit($bits)) {
                continue;
            }

            $bits = (int) $bits;

            if ($bits > strlen($a) * 8) {
                continue;
            }

            $bytes = intdiv($bits, 8);
            $resto = $bits % 8;

            if (substr($a, 0, $bytes) !== substr($r, 0, $bytes)) {
                continue;
            }

            if ($resto === 0) {
                return true;
            }

            $mascara = (0xFF << (8 - $resto)) & 0xFF;

            if ((ord($a[$bytes]) & $mascara) === (ord($r[$bytes]) & $mascara)) {
                return true;
            }
        }

        return false;
    }
    public function userAgent(): string
    {
        return $this->header('user-agent') ?? '';
    }

    public function expectsJson(): bool
    {
        $accept = strtolower($this->header('accept') ?? '');

        return str_contains($accept, 'application/json')
            || str_starts_with($this->path, '/api/')
            || str_contains(strtolower($this->header('content-type') ?? ''), 'application/json');
    }

    /** @return array<string, mixed>|null */
    public function file(string $key): ?array
    {
        $file = $this->files[$key] ?? null;

        if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return null;
        }

        return $file;
    }

    public function hasFile(string $key): bool
    {
        return $this->file($key) !== null;
    }

    // -----------------------------------------------------------------
    // Usuario autenticado
    // -----------------------------------------------------------------

    public function setUser(?Model $user): void
    {
        $this->user = $user;
    }

    public function user(): ?Model
    {
        return $this->user;
    }

    /**
     * Valida la entrada y devuelve solo los datos validados.
     *
     * @param array<string, string|list<string>> $rules
     * @return array<string, mixed>
     * @throws ValidationException
     */
    public function validate(array $rules, array $messages = []): array
    {
        return Validator::make($this->all(), $rules, $messages)->validate();
    }
}
