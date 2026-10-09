<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Respuesta HTTP.
 *
 * Los helpers json()/success()/error() reproducen exactamente el sobre
 * {success, message, data, errors} que ya consume el frontend, para que la
 * migracion del backend no obligue a tocar el cliente.
 */
final class Response
{
    /** @var array<string, string> */
    private array $headers = [];

    /**
     * Emisor de una respuesta en flujo. Si esta puesto, send() lo
     * ejecuta en lugar de imprimir $content.
     *
     * @var (callable():void)|null
     */
    private $stream = null;

    private function __construct(
        private string $content = '',
        private int $status = 200
    ) {
    }

    public static function make(string $content = '', int $status = 200): self
    {
        return new self($content, $status);
    }

    public static function json(mixed $data, int $status = 200): self
    {
        $response = new self(
            (string) json_encode(
                $data,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR
            ),
            $status
        );
        $response->headers['Content-Type'] = 'application/json; charset=utf-8';

        return $response;
    }

    /** Respuesta correcta con el sobre estandar de la API. */
    public static function success(mixed $data = null, ?string $message = null, int $status = 200): self
    {
        $payload = ['success' => true];

        if ($message !== null) {
            $payload['message'] = $message;
        }

        if ($data !== null) {
            $payload['data'] = $data;
        }

        return self::json($payload, $status);
    }

    /**
     * Respuesta de error con el sobre estandar.
     *
     * @param array<string, list<string>> $errors
     */
    public static function error(string $message, int $status = 400, array $errors = []): self
    {
        $payload = ['success' => false, 'message' => $message];

        if ($errors !== []) {
            $payload['errors'] = $errors;
        }

        return self::json($payload, $status);
    }

    /**
     * Lista paginada: devuelve data y meta al mismo nivel, igual que
     * esperaba el frontend con los paginadores de Laravel.
     *
     * @param array{data: list<mixed>, meta: array<string, int>} $paginated
     */
    public static function paginated(array $paginated, ?string $message = null): self
    {
        $payload = [
            'success' => true,
            'data' => $paginated['data'],
            'meta' => $paginated['meta'],
        ];

        if ($message !== null) {
            $payload['message'] = $message;
        }

        return self::json($payload);
    }

    public static function created(mixed $data = null, ?string $message = null): self
    {
        return self::success($data, $message, 201);
    }

    public static function noContent(): self
    {
        return new self('', 204);
    }

    public static function html(string $html, int $status = 200): self
    {
        $response = new self($html, $status);
        $response->headers['Content-Type'] = 'text/html; charset=utf-8';

        return $response;
    }

    public static function redirect(string $url, int $status = 302): self
    {
        $response = new self('', $status);
        $response->headers['Location'] = $url;

        return $response;
    }

    /**
     * Respuesta que se va escribiendo mientras se genera, en lugar de
     * armarse completa en memoria.
     *
     * La usa el preconteo en vivo: el flujo de eventos del servidor (SSE)
     * no tiene final, va emitiendo mientras el cliente escucha. El
     * callback escribe con echo y se encarga de empujar la salida.
     *
     * @param callable():void $emisor
     */
    public static function stream(callable $emisor, string $contentType = 'text/event-stream'): self
    {
        $response = new self('', 200);
        $response->stream = $emisor;
        $response->headers['Content-Type'] = $contentType;
        $response->headers['Cache-Control'] = 'no-cache, no-store';
        // Le dice a nginx que no acumule la respuesta: sin esto, el flujo
        // de eventos llega a bloques y deja de ser en vivo.
        $response->headers['X-Accel-Buffering'] = 'no';
        $response->headers['Connection'] = 'keep-alive';

        return $response;
    }

    /** Descarga de un archivo ya generado en disco (reportes PDF/CSV/Excel). */
    public static function download(string $path, ?string $filename = null, ?string $mime = null): self
    {
        if (!is_file($path) || !is_readable($path)) {
            return self::error('El archivo solicitado no existe.', 404);
        }

        $filename ??= basename($path);
        $response = new self((string) file_get_contents($path), 200);
        $response->headers['Content-Type'] = $mime ?? self::guessMime($path);
        $response->headers['Content-Disposition'] = sprintf(
            'attachment; filename="%s"',
            str_replace('"', '', $filename)
        );
        $response->headers['Content-Length'] = (string) filesize($path);
        // Un reporte descargado no debe quedar en cache compartida.
        $response->headers['Cache-Control'] = 'private, no-store';

        return $response;
    }

    private static function guessMime(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'pdf' => 'application/pdf',
            'csv' => 'text/csv; charset=utf-8',
            'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'xls' => 'application/vnd.ms-excel',
            'json' => 'application/json',
            'zip' => 'application/zip',
            default => 'application/octet-stream',
        };
    }

    public function header(string $name, string $value): self
    {
        $this->headers[$name] = $value;

        return $this;
    }

    /** @param array<string, string> $headers */
    public function withHeaders(array $headers): self
    {
        foreach ($headers as $name => $value) {
            $this->headers[$name] = $value;
        }

        return $this;
    }

    public function status(): int
    {
        return $this->status;
    }

    public function content(): string
    {
        return $this->content;
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return $this->headers;
    }

    /** Devuelve el cuerpo JSON decodificado. Lo usan los tests. */
    public function decoded(): mixed
    {
        return json_decode($this->content, true);
    }

    /** Indica si la respuesta se emite en flujo. */
    public function isStream(): bool
    {
        return $this->stream !== null;
    }

    public function send(): void
    {
        if (!headers_sent()) {
            http_response_code($this->status);

            foreach ($this->headers as $name => $value) {
                header($name . ': ' . $value, true);
            }
        }

        if ($this->stream !== null) {
            ($this->stream)();

            return;
        }

        if ($this->status !== 204) {
            echo $this->content;
        }
    }
}
